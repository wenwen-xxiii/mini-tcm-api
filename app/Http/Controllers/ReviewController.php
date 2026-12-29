<?php

namespace App\Http\Controllers;

use App\Http\Resources\GitSyncRecordResource;
use App\Http\Resources\TestCaseProposalResource;
use App\Http\Resources\TestCaseResource;
use App\Jobs\CommitApprovedTestsJob;
use App\Models\GitSyncRecord;
use App\Models\TestCase;
use App\Models\TestCaseProposal;
use App\Services\VectorSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReviewController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['sometimes', Rule::in(['pending_review', 'approved', 'rejected', 'all'])],
            'component_id' => ['sometimes', 'integer', 'exists:components,id'],
        ]);

        $status = (string) $request->query('status', 'pending_review');

        $proposals = TestCaseProposal::with(['component', 'targetTestCase', 'gitSyncRecords'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->filled('component_id'), fn ($q) => $q->where('component_id', $request->integer('component_id')))
            ->latest()
            ->paginate(20);

        return TestCaseProposalResource::collection($proposals);
    }

    public function approve(Request $request, TestCaseProposal $proposal, VectorSearchService $vectorSearch): JsonResponse
    {
        $validated = $request->validate([
            'version' => ['sometimes', 'integer', 'min:1'],
            'title' => ['sometimes', 'string', 'max:255'],
            'steps' => ['sometimes', 'array', 'min:1'],
            'steps.*' => ['required_with:steps', 'string'],
            'expected_result' => ['sometimes', 'string'],
            'playwright_script' => ['sometimes', 'string'],
        ]);

        if (isset($validated['version']) && (int) $validated['version'] !== (int) $proposal->version) {
            return response()->json([
                'message' => 'This proposal was modified by another reviewer. Refresh and review the latest version.',
            ], 409);
        }

        if ($proposal->status !== 'pending_review') {
            return response()->json([
                'message' => "Proposal has already been {$proposal->status}.",
            ], 409);
        }

        $userId = $request->user()->id;

        [$testCase, $gitSync] = DB::transaction(function () use ($proposal, $validated, $userId, $vectorSearch) {
            $title = $validated['title'] ?? $proposal->proposed_title;
            $steps = $validated['steps'] ?? $proposal->proposed_steps;
            $expected = $validated['expected_result'] ?? $proposal->proposed_expected_result;
            $script = $validated['playwright_script'] ?? $proposal->proposed_script;

            $component = $proposal->component()->firstOrFail();
            $specPath = "tests/{$component->slug}.spec.ts";

            if ($proposal->target_test_case_id && $proposal->targetTestCase) {
                $testCase = $proposal->targetTestCase;
                $testCase->update([
                    'title' => $title,
                    'steps' => $steps,
                    'expected_result' => $expected,
                    'playwright_script' => $script,
                    'spec_file_path' => $testCase->spec_file_path ?: $specPath,
                    'source_doc_id' => $proposal->component_doc_id,
                    'status' => 'approved',
                    'approved_by' => $userId,
                    'approved_at' => now(),
                    'rejection_reason' => null,
                    'version' => $testCase->version + 1,
                ]);
            } else {
                $testCase = TestCase::create([
                    'component_id' => $proposal->component_id,
                    'title' => $title,
                    'steps' => $steps,
                    'expected_result' => $expected,
                    'playwright_script' => $script,
                    'spec_file_path' => $specPath,
                    'source_doc_id' => $proposal->component_doc_id,
                    'status' => 'approved',
                    'approved_by' => $userId,
                    'approved_at' => now(),
                    'version' => 1,
                ]);
            }

            $embedding = $vectorSearch->embed($title.' '.implode(' ', $steps).' '.$expected);
            $vectorSearch->persistTestCaseEmbedding($testCase, $embedding);

            $proposal->update([
                'target_test_case_id' => $testCase->id,
                'proposed_title' => $title,
                'proposed_steps' => $steps,
                'proposed_expected_result' => $expected,
                'proposed_script' => $script,
                'status' => 'approved',
                'reviewed_by' => $userId,
                'reviewed_at' => now(),
                'version' => $proposal->version + 1,
            ]);

            $gitSync = GitSyncRecord::create([
                'component_id' => $component->id,
                'test_case_id' => $testCase->id,
                'proposal_id' => $proposal->id,
                'approved_by' => $userId,
                'repo_name' => (string) config('services.github.e2e_repo', 'sc-frontend-e2e'),
                'branch_name' => "e2e/component-{$component->slug}-rev-{$proposal->component_doc_id}",
                'status' => 'queued',
            ]);

            return [$testCase, $gitSync];
        });

        CommitApprovedTestsJob::dispatch($gitSync);

        return response()->json([
            'proposal' => new TestCaseProposalResource($proposal->fresh(['component', 'targetTestCase', 'gitSyncRecords'])),
            'test_case' => new TestCaseResource($testCase->fresh()),
            'git_sync' => new GitSyncRecordResource($gitSync->fresh()),
        ]);
    }

    public function reject(Request $request, TestCaseProposal $proposal): JsonResponse
    {
        $validated = $request->validate([
            'version' => ['sometimes', 'integer', 'min:1'],
            'rejection_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        if (isset($validated['version']) && (int) $validated['version'] !== (int) $proposal->version) {
            return response()->json([
                'message' => 'This proposal was modified by another reviewer. Refresh and review the latest version.',
            ], 409);
        }

        if ($proposal->status !== 'pending_review') {
            return response()->json([
                'message' => "Proposal has already been {$proposal->status}.",
            ], 409);
        }

        $proposal->update([
            'status' => 'rejected',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'rejection_reason' => $validated['rejection_reason'] ?? null,
            'version' => $proposal->version + 1,
        ]);

        return response()->json([
            'proposal' => new TestCaseProposalResource($proposal->fresh(['component', 'targetTestCase'])),
        ]);
    }

    public function retryGitSync(GitSyncRecord $gitSync): JsonResponse
    {
        $gitSync->update([
            'status' => 'queued',
            'error_message' => null,
        ]);

        CommitApprovedTestsJob::dispatch($gitSync);

        return response()->json([
            'data' => new GitSyncRecordResource($gitSync->fresh()),
            'message' => 'Git PR sync re-queued.',
        ]);
    }
}
