<?php

namespace App\Http\Controllers;

use App\Http\Resources\TestRunResource;
use App\Jobs\FileJiraBugJob;
use App\Models\TestArtifact;
use App\Models\TestRun;
use App\Models\TestRunResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CiIngestController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $expectedSecret = (string) config('services.ci.ingest_secret', '');
        $providedSecret = (string) $request->header('X-CI-Secret', '');

        if ($expectedSecret === '' || ! hash_equals($expectedSecret, $providedSecret)) {
            return response()->json(['message' => 'Invalid CI ingest secret.'], 401);
        }

        $validated = $request->validate([
            'test_run_id' => ['sometimes', 'nullable', 'integer', 'exists:test_runs,id'],
            'component_id' => ['nullable', 'integer', 'exists:components,id'],
            'suite_name' => ['nullable', 'string', 'max:100'],
            'browsers' => ['required', 'array', 'min:1'],
            'browsers.*' => ['required', Rule::in(['chromium', 'firefox', 'webkit'])],
            'trigger_source' => ['sometimes', Rule::in(['ci_deploy', 'nightly', 'manual'])],
            'target_url' => ['required', 'url'],
            'results' => ['required', 'array', 'min:1'],
            'results.*.test_case_id' => ['nullable', 'integer', 'exists:test_cases,id'],
            'results.*.browser' => ['required', Rule::in(['chromium', 'firefox', 'webkit'])],
            'results.*.title' => ['required', 'string', 'max:255'],
            'results.*.status' => ['required', Rule::in(['passed', 'failed', 'flaky', 'skipped'])],
            'results.*.duration_ms' => ['nullable', 'integer', 'min:0'],
            'results.*.failed_step' => ['nullable', 'string'],
            'results.*.error_message' => ['nullable', 'string'],
            'results.*.error_stack' => ['nullable', 'string'],
            'results.*.artifacts' => ['sometimes', 'array'],
            'results.*.artifacts.*.type' => ['required', Rule::in(['screenshot', 'video', 'trace', 'html_report'])],
            'results.*.artifacts.*.storage_disk' => ['sometimes', Rule::in(['s3', 'r2', 'local'])],
            'results.*.artifacts.*.storage_key' => ['required', 'string', 'max:500'],
            'results.*.artifacts.*.mime_type' => ['required', 'string', 'max:100'],
            'results.*.artifacts.*.size_bytes' => ['nullable', 'integer', 'min:0'],
        ]);

        $passed = 0;
        $failed = 0;
        $flaky = 0;

        foreach ($validated['results'] as $row) {
            if ($row['status'] === 'passed') {
                $passed++;
            } elseif ($row['status'] === 'flaky') {
                $passed++;
                $flaky++;
            } elseif ($row['status'] === 'failed') {
                $failed++;
            }
        }

        if (! empty($validated['test_run_id'])) {
            $run = TestRun::findOrFail($validated['test_run_id']);
            $run->results()->delete();
            $run->update([
                'browsers' => array_values(array_unique($validated['browsers'])),
                'target_url' => $validated['target_url'],
                'status' => $failed > 0 ? 'failed' : 'passed',
                'passed_count' => $passed,
                'failed_count' => $failed,
                'flaky_count' => $flaky,
                'finished_at' => now(),
            ]);
        } else {
            $run = TestRun::create([
                'component_id' => $validated['component_id'] ?? null,
                'suite_name' => $validated['suite_name'] ?? 'ci-suite',
                'browsers' => array_values(array_unique($validated['browsers'])),
                'trigger_source' => $validated['trigger_source'] ?? 'ci_deploy',
                'target_url' => $validated['target_url'],
                'status' => $failed > 0 ? 'failed' : 'passed',
                'passed_count' => $passed,
                'failed_count' => $failed,
                'flaky_count' => $flaky,
                'started_at' => now(),
                'finished_at' => now(),
            ]);
        }

        foreach ($validated['results'] as $row) {
            $result = TestRunResult::create([
                'test_run_id' => $run->id,
                'test_case_id' => $row['test_case_id'] ?? null,
                'browser' => $row['browser'],
                'title' => $row['title'],
                'status' => $row['status'],
                'duration_ms' => $row['duration_ms'] ?? null,
                'failed_step' => $row['failed_step'] ?? null,
                'error_message' => $row['error_message'] ?? null,
                'error_stack' => $row['error_stack'] ?? null,
            ]);

            foreach ($row['artifacts'] ?? [] as $art) {
                TestArtifact::create([
                    'test_run_id' => $run->id,
                    'test_run_result_id' => $result->id,
                    'type' => $art['type'],
                    'storage_disk' => $art['storage_disk'] ?? 's3',
                    'storage_key' => $art['storage_key'],
                    'mime_type' => $art['mime_type'],
                    'size_bytes' => $art['size_bytes'] ?? null,
                ]);
            }

            if ($row['status'] === 'failed' && $run->component?->auto_file_jira) {
                FileJiraBugJob::dispatch($result, null, 'auto');
            }
        }

        return (new TestRunResource($run->load(['component', 'results.artifacts', 'artifacts'])))
            ->response()
            ->setStatusCode(201);
    }
}
