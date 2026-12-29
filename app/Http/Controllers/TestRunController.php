<?php

namespace App\Http\Controllers;

use App\Http\Resources\TestRunResource;
use App\Jobs\RunTestsJob;
use App\Models\Component;
use App\Models\TestArtifact;
use App\Models\TestEnvironment;
use App\Models\TestRun;
use App\Services\ArtifactStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TestRunController extends Controller
{
    public function globalIndex(Request $request): AnonymousResourceCollection
    {
        $runs = TestRun::with('component')
            ->when($request->filled('component_id'), fn ($q) => $q->where('component_id', $request->integer('component_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate(20);

        return TestRunResource::collection($runs);
    }

    public function index(Component $component): AnonymousResourceCollection
    {
        $runs = $component->testRuns()->latest()->get();

        return TestRunResource::collection($runs);
    }

    public function store(Request $request, ?Component $component = null): JsonResponse
    {
        $validated = $request->validate([
            'component_id' => ['sometimes', 'nullable', 'integer', 'exists:components,id'],
            'suite_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'browsers' => ['sometimes', 'array', 'min:1'],
            'browsers.*' => ['required_with:browsers', Rule::in(['chromium', 'firefox', 'webkit'])],
            'test_environment_id' => ['sometimes', 'nullable', 'integer', 'exists:test_environments,id'],
            'target_url' => ['sometimes', 'nullable', 'url'],
            'e2e_test_user_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'e2e_test_user_password' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $environment = ! empty($validated['test_environment_id'])
            ? TestEnvironment::find($validated['test_environment_id'])
            : null;

        $targetComponentId = $component?->id ?? ($validated['component_id'] ?? null);
        $browsers = $validated['browsers'] ?? ['chromium'];
        $allowedUrls = config('services.ci.staging_urls', []);
        $targetUrl = ! empty($validated['target_url'])
            ? $validated['target_url']
            : ($environment?->target_url ?: ($allowedUrls[0] ?? 'https://staging.sc-frontend.example.com'));

        $this->assertTargetUrlAllowed($targetUrl, $allowedUrls);

        $run = TestRun::create([
            'component_id' => $targetComponentId,
            'suite_name' => $validated['suite_name'] ?? ($targetComponentId ? null : 'full-suite'),
            'browsers' => array_values(array_unique($browsers)),
            'trigger_source' => 'manual',
            'target_url' => $targetUrl,
            'triggered_by' => $request->user()?->id,
            'status' => 'queued',
            'passed_count' => 0,
            'failed_count' => 0,
            'flaky_count' => 0,
            'started_at' => null,
            'finished_at' => null,
        ]);

        $e2eEmail = trim((string) ($validated['e2e_test_user_email'] ?? $environment?->e2e_test_user_email ?? ''));
        $e2ePassword = (string) ($validated['e2e_test_user_password'] ?? $environment?->e2e_test_user_password ?? '');
        if ($e2eEmail !== '' || $e2ePassword !== '') {
            Cache::put(
                "test_run:{$run->id}:e2e_creds",
                Crypt::encryptString((string) json_encode([
                    'email' => $e2eEmail,
                    'password' => $e2ePassword,
                ])),
                now()->addMinutes(30)
            );
        }

        RunTestsJob::dispatch($run);

        return (new TestRunResource($run->fresh('component')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(TestRun $run): TestRunResource
    {
        $run->load([
            'component',
            'results.artifacts',
            'results.jiraIssues',
            'artifacts',
        ]);

        return new TestRunResource($run);
    }

    public function artifactUrl(TestRun $run, TestArtifact $artifact, ArtifactStorageService $storageService): JsonResponse
    {
        if ($artifact->test_run_id !== $run->id) {
            return response()->json(['message' => 'Artifact does not belong to this run.'], 404);
        }

        return response()->json([
            'url' => $storageService->signedUrl($artifact),
            'expires_in_seconds' => 900,
        ]);
    }

    /**
     * @param  array<int, string>  $allowedUrls
     *
     * @throws ValidationException
     */
    private function assertTargetUrlAllowed(string $targetUrl, array $allowedUrls): void
    {
        if (! app()->isProduction()) {
            return;
        }

        if ($allowedUrls !== []) {
            $normalizedTarget = rtrim($targetUrl, '/');
            $allowed = collect($allowedUrls)->contains(fn (string $url) => str_starts_with($normalizedTarget, rtrim($url, '/')));
            if (! $allowed) {
                throw ValidationException::withMessages([
                    'target_url' => ['The target_url must match an allowlisted sc-frontend staging or preview origin.'],
                ]);
            }
        }
    }
}
