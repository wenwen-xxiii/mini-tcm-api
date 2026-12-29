<?php

namespace App\Jobs;

use App\Models\TestArtifact;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\TestRunResult;
use App\Services\PlaywrightStepCompiler;
use App\Services\SecretRedactor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class RunTestsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public TestRun $testRun) {}

    public function handle(): void
    {
        $run = $this->testRun->fresh(['component']);
        if (! $run) {
            return;
        }

        $run->update([
            'status' => 'running',
            'started_at' => now(),
            'error_summary' => null,
        ]);

        try {
            $runner = strtolower((string) config('services.playwright.runner', 'simulated'));

            match ($runner) {
                'github_actions' => $this->dispatchGitHubActions($run),
                'local' => $this->runLocalPlaywright($run),
                default => $this->runSimulated($run),
            };
        } catch (Throwable $e) {
            $run->update([
                'status' => 'errored',
                'error_summary' => SecretRedactor::redact($e->getMessage()),
                'finished_at' => now(),
            ]);

            throw $e;
        }
    }

    private function dispatchGitHubActions(TestRun $run): void
    {
        $token = (string) config('services.github.token', '');
        $repo = (string) config('services.github.e2e_repo', '');
        $branch = (string) config('services.github.base_branch', 'main');
        $workflow = (string) config('services.playwright.workflow_file', 'playwright.yml');

        if ($token === '' || ! str_contains($repo, '/')) {
            throw new RuntimeException('GITHUB_TOKEN and GITHUB_E2E_REPO (owner/repo) are required for github_actions runner.');
        }

        $browsers = is_array($run->browsers) && count($run->browsers) > 0
            ? $run->browsers
            : ['chromium'];

        $inputs = [
            'test_run_id' => (string) $run->id,
            'target_url' => (string) $run->target_url,
            'browsers' => implode(',', $browsers),
        ];

        if ($run->component?->slug) {
            $inputs['spec_filter'] = "tests/{$run->component->slug}.spec.ts";
        }

        $response = Http::withToken($token)
            ->accept('application/vnd.github+json')
            ->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
            ->timeout(30)
            ->post("https://api.github.com/repos/{$repo}/actions/workflows/{$workflow}/dispatches", [
                'ref' => $branch,
                'inputs' => $inputs,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException(
                'Failed to dispatch GitHub Actions Playwright workflow ('.$response->status().'): '
                .SecretRedactor::redact($response->body())
            );
        }

        // Run stays in 'running' state until CI posts results back to POST /api/ci/runs/ingest
    }

    private function runLocalPlaywright(TestRun $run): void
    {
        $e2eDir = (string) config('services.playwright.e2e_dir', base_path('../sc-frontend-e2e'));
        if (! is_dir($e2eDir)) {
            throw new RuntimeException("PLAYWRIGHT_E2E_DIR does not exist: {$e2eDir}");
        }

        $browsers = is_array($run->browsers) && count($run->browsers) > 0
            ? $run->browsers
            : ['chromium'];

        $approvedCases = $run->component_id
            ? TestCase::with('component')
                ->where('component_id', $run->component_id)
                ->where('status', 'approved')
                ->orderBy('id')
                ->get()
            : TestCase::with('component')
                ->where('status', 'approved')
                ->orderBy('id')
                ->get();

        $generatedRelDir = null;
        $generatedAbsDir = null;

        if ($approvedCases->isNotEmpty()) {
            $generatedRelDir = "tests/.generated/run-{$run->id}";
            $generatedAbsDir = $e2eDir.DIRECTORY_SEPARATOR.'tests'.DIRECTORY_SEPARATOR.'.generated'.DIRECTORY_SEPARATOR."run-{$run->id}";
            File::ensureDirectoryExists($generatedAbsDir);

            foreach ($approvedCases as $testCase) {
                $script = $this->buildPlaywrightSpecForTestCase($testCase);
                file_put_contents(
                    $generatedAbsDir.DIRECTORY_SEPARATOR."tc-{$testCase->id}.spec.ts",
                    $script
                );
            }
        }

        $args = ['npx', 'playwright', 'test'];
        if ($generatedRelDir !== null) {
            $args[] = $generatedRelDir;
        }
        $args[] = '--reporter=json';
        foreach ($browsers as $browser) {
            $args[] = '--project='.$browser;
        }

        $resultsFile = $e2eDir.DIRECTORY_SEPARATOR.'test-results'.DIRECTORY_SEPARATOR.'results.json';
        if (file_exists($resultsFile)) {
            @unlink($resultsFile);
        }

        $e2eEmail = config('services.playwright.test_user_email');
        $e2ePassword = config('services.playwright.test_user_password');

        $encryptedCreds = Cache::pull("test_run:{$run->id}:e2e_creds");
        if (is_string($encryptedCreds) && $encryptedCreds !== '') {
            try {
                $creds = json_decode(Crypt::decryptString($encryptedCreds), true);
                if (is_array($creds)) {
                    if (! empty($creds['email'])) {
                        $e2eEmail = (string) $creds['email'];
                    }
                    if (! empty($creds['password'])) {
                        $e2ePassword = (string) $creds['password'];
                    }
                }
            } catch (Throwable) {
                // Fall back to configured env credentials if decryption fails
            }
        }

        try {
            $process = Process::path($e2eDir)
                ->timeout(540)
                ->env(array_filter([
                    'SC_FRONTEND_STAGING_URL' => (string) $run->target_url,
                    'CI' => 'true',
                    'E2E_TEST_USER_EMAIL' => $e2eEmail,
                    'E2E_TEST_USER_PASSWORD' => $e2ePassword,
                ], fn ($v) => $v !== null && $v !== ''))
                ->run($args);

            $rawJson = file_exists($resultsFile)
                ? (string) file_get_contents($resultsFile)
                : $process->output();
        } finally {
            if ($generatedAbsDir !== null && is_dir($generatedAbsDir)) {
                File::deleteDirectory($generatedAbsDir);
            }
        }

        $decoded = json_decode($rawJson, true);
        if (! is_array($decoded) || ! isset($decoded['suites'])) {
            throw new RuntimeException(
                'Playwright did not produce valid JSON output. Exit code: '
                .$process->exitCode().'. Output: '.mb_substr($process->errorOutput() ?: $process->output(), 0, 600)
            );
        }

        $passed = 0;
        $failed = 0;
        $flaky = 0;
        $cacheResults = [];
        $diskName = (string) config('filesystems.uploads_disk', config('filesystems.default', 'local'));

        $walkSuite = function (array $suite, string $prefix = '', ?int $testCaseId = null) use (&$walkSuite, $run, &$passed, &$failed, &$flaky, &$cacheResults, $diskName): void {
            $suiteFile = (string) ($suite['file'] ?? '');
            $suiteTitle = trim((string) ($suite['title'] ?? ''));

            if ($testCaseId === null && preg_match('/tc-(\d+)\.spec\.ts$/', $suiteFile.' '.$suiteTitle, $matches)) {
                $testCaseId = (int) $matches[1];
            }

            $isGeneratedFileTitle = $testCaseId !== null
                && (str_contains($suiteTitle, "tc-{$testCaseId}.spec.ts") || str_contains($suiteTitle, '.generated/'));

            $nextPrefix = ($suiteTitle !== '' && ! $isGeneratedFileTitle)
                ? ($prefix !== '' ? "{$prefix} > {$suiteTitle}" : $suiteTitle)
                : $prefix;

            foreach ($suite['specs'] ?? [] as $spec) {
                foreach ($spec['tests'] ?? [] as $test) {
                    $browser = in_array($test['projectName'] ?? '', ['chromium', 'firefox', 'webkit'], true)
                        ? (string) $test['projectName']
                        : 'chromium';

                    $attempts = $test['results'] ?? [];
                    $last = end($attempts) ?: [];
                    $testStatus = (string) ($test['status'] ?? '');
                    $lastStatus = (string) ($last['status'] ?? '');

                    if ($testStatus === 'flaky') {
                        $status = 'flaky';
                        $passed++;
                        $flaky++;
                    } elseif ($testStatus === 'skipped' || $lastStatus === 'skipped') {
                        $status = 'skipped';
                    } elseif ($testStatus === 'expected' || $lastStatus === 'passed') {
                        $status = 'passed';
                        $passed++;
                    } else {
                        $status = 'failed';
                        $failed++;
                    }

                    $err = $last['error'] ?? ($last['errors'][0] ?? null);
                    $title = $nextPrefix !== '' ? "{$nextPrefix} > ".($spec['title'] ?? 'Untitled') : (string) ($spec['title'] ?? 'Untitled');

                    $result = TestRunResult::create([
                        'test_run_id' => $run->id,
                        'test_case_id' => $testCaseId,
                        'browser' => $browser,
                        'title' => mb_substr($title, 0, 255),
                        'status' => $status,
                        'duration_ms' => isset($last['duration']) ? (int) round((float) $last['duration']) : null,
                        'failed_step' => isset($err['location']['file'])
                            ? $err['location']['file'].':'.($err['location']['line'] ?? 0)
                            : null,
                        'error_message' => isset($err['message']) ? mb_substr((string) $err['message'], 0, 1000) : null,
                        'error_stack' => isset($err['stack']) ? mb_substr((string) $err['stack'], 0, 4000) : null,
                        'retry_count' => max(0, count($attempts) - 1),
                    ]);

                    foreach ($last['attachments'] ?? [] as $att) {
                        $attPath = (string) ($att['path'] ?? '');
                        $attMime = (string) ($att['contentType'] ?? 'application/octet-stream');
                        $attName = strtolower((string) ($att['name'] ?? '').' '.$attMime);
                        $type = str_contains($attName, 'screenshot') || str_contains($attName, 'image/')
                            ? 'screenshot'
                            : (str_contains($attName, 'video') ? 'video' : (str_contains($attName, 'trace') || str_contains($attName, 'zip') ? 'trace' : null));

                        if ($type && $attPath !== '' && file_exists($attPath)) {
                            $storageKey = "runs/{$run->id}/result-{$result->id}-".basename($attPath);
                            Storage::disk($diskName)->put(
                                $storageKey,
                                (string) file_get_contents($attPath),
                                ['ContentType' => $attMime]
                            );

                            TestArtifact::create([
                                'test_run_id' => $run->id,
                                'test_run_result_id' => $result->id,
                                'type' => $type,
                                'storage_disk' => $diskName,
                                'storage_key' => $storageKey,
                                'mime_type' => $attMime,
                                'size_bytes' => filesize($attPath) ?: null,
                            ]);
                        }
                    }

                    $cacheResults[] = [
                        'id' => $result->id,
                        'test_case_id' => $testCaseId,
                        'browser' => $browser,
                        'title' => $result->title,
                        'status' => $status,
                    ];

                    if ($status === 'failed' && $run->component?->auto_file_jira) {
                        FileJiraBugJob::dispatch($result, $run->triggered_by, 'auto');
                    }
                }
            }

            foreach ($suite['suites'] ?? [] as $child) {
                $walkSuite($child, $nextPrefix, $testCaseId);
            }
        };

        foreach ($decoded['suites'] as $suite) {
            $walkSuite($suite);
        }

        Cache::put("test_run:{$run->id}:results", $cacheResults, now()->addDay());

        $run->update([
            'status' => $failed > 0 ? 'failed' : 'passed',
            'passed_count' => $passed,
            'failed_count' => $failed,
            'flaky_count' => $flaky,
            'finished_at' => now(),
        ]);
    }

    private function runSimulated(TestRun $run): void
    {
        $browsers = is_array($run->browsers) && count($run->browsers) > 0
            ? $run->browsers
            : ['chromium'];

        $approvedCases = $run->component_id
            ? TestCase::where('component_id', $run->component_id)->where('status', 'approved')->get()
            : TestCase::where('status', 'approved')->get();

        $passed = 0;
        $failed = 0;
        $flaky = 0;
        $cacheResults = [];

        foreach ($browsers as $browser) {
            foreach ($approvedCases as $testCase) {
                $roll = random_int(1, 100);
                $status = $roll <= 85 ? 'passed' : ($roll <= 92 ? 'flaky' : 'failed');
                $durationMs = random_int(180, 2400);

                if ($status === 'passed') {
                    $passed++;
                } elseif ($status === 'flaky') {
                    $passed++;
                    $flaky++;
                } else {
                    $failed++;
                }

                $failedStep = $status === 'failed'
                    ? ($testCase->steps[0] ?? 'Assert element visibility on staging URL')
                    : null;

                $result = TestRunResult::create([
                    'test_run_id' => $run->id,
                    'test_case_id' => $testCase->id,
                    'browser' => (string) $browser,
                    'title' => $testCase->title,
                    'status' => $status,
                    'duration_ms' => $durationMs,
                    'failed_step' => $failedStep,
                    'error_message' => $status === 'failed'
                        ? "Expected locator to be visible within 5000ms on {$run->target_url}"
                        : null,
                    'error_stack' => $status === 'failed'
                        ? "Error: expect(locator).toBeVisible()\n    at {$testCase->spec_file_path}:12:5"
                        : null,
                    'retry_count' => $status === 'flaky' ? 1 : 0,
                ]);

                $cacheResults[] = [
                    'id' => $result->id,
                    'test_case_id' => $testCase->id,
                    'browser' => (string) $browser,
                    'title' => $testCase->title,
                    'status' => $status,
                ];

                if ($status === 'failed' && $run->component?->auto_file_jira) {
                    FileJiraBugJob::dispatch($result, $run->triggered_by, 'auto');
                }
            }
        }

        Cache::put("test_run:{$run->id}:results", $cacheResults, now()->addDay());

        $run->update([
            'status' => $failed > 0 ? 'failed' : 'passed',
            'passed_count' => $passed,
            'failed_count' => $failed,
            'flaky_count' => $flaky,
            'finished_at' => now(),
        ]);
    }

    private function buildPlaywrightSpecForTestCase(TestCase $testCase): string
    {
        return (new PlaywrightStepCompiler)->compile($testCase);
    }
}
