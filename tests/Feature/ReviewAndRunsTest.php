<?php

namespace Tests\Feature;

use App\Jobs\CommitApprovedTestsJob;
use App\Jobs\RunTestsJob;
use App\Models\Component;
use App\Models\ComponentDoc;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestCaseProposal;
use App\Models\TestRun;
use App\Models\TestRunResult;
use App\Models\User;
use App\Services\PlaywrightStepCompiler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReviewAndRunsTest extends TestCase
{
    use RefreshDatabase;

    public function test_approving_proposal_records_human_approval_and_queues_git_pr_job(): void
    {
        Queue::fake();

        $member = User::factory()->create(['role' => User::ROLE_MEMBER]);
        $component = Component::create([
            'name' => 'LoginForm',
            'route' => '/login',
            'description' => 'Auth form',
        ]);

        $doc = ComponentDoc::create([
            'component_id' => $component->id,
            'version' => 1,
            'markdown_content' => "---\ncomponent: LoginForm\nroute: /login\ntest_ids:\n  - login-submit\n---\n## Inputs\n## Validations\n## States\n## Expected Behavior",
            'frontmatter' => ['component' => 'LoginForm', 'route' => '/login', 'test_ids' => ['login-submit']],
            'content_hash' => hash('sha256', 'v1'),
            'generation_status' => 'completed',
            'created_by' => $member->id,
        ]);

        $proposal = TestCaseProposal::create([
            'component_id' => $component->id,
            'component_doc_id' => $doc->id,
            'ai_provider' => 'gemini',
            'ai_model' => 'gemini-2.0-flash',
            'proposed_title' => 'User can sign in',
            'proposed_steps' => ['Navigate to /login', 'Submit valid credentials'],
            'proposed_expected_result' => 'Redirects to dashboard',
            'proposed_script' => "import { test } from '@playwright/test';",
            'status' => 'pending_review',
            'version' => 1,
        ]);

        // Stale version should return 409 Conflict
        $this->actingAs($member)->postJson("/api/proposals/{$proposal->id}/approve", [
            'version' => 99,
        ])->assertStatus(409);

        // Valid approval promotes test case and queues GitHub PR sync
        $response = $this->actingAs($member)->postJson("/api/proposals/{$proposal->id}/approve", [
            'version' => 1,
        ]);

        $response->assertOk()
            ->assertJsonPath('test_case.status', 'approved')
            ->assertJsonPath('test_case.approved_by', $member->id)
            ->assertJsonPath('git_sync.status', 'queued');

        Queue::assertPushed(CommitApprovedTestsJob::class);
    }

    public function test_rejecting_proposal_does_not_queue_git_sync(): void
    {
        Queue::fake();

        $member = User::factory()->create(['role' => User::ROLE_MEMBER]);
        $component = Component::create([
            'name' => 'LoginForm',
            'route' => '/login',
            'description' => 'Auth form',
        ]);
        $doc = ComponentDoc::create([
            'component_id' => $component->id,
            'version' => 1,
            'markdown_content' => 'doc',
            'frontmatter' => ['component' => 'LoginForm', 'route' => '/login', 'test_ids' => ['id']],
            'content_hash' => hash('sha256', 'doc'),
            'generation_status' => 'completed',
            'created_by' => $member->id,
        ]);
        $proposal = TestCaseProposal::create([
            'component_id' => $component->id,
            'component_doc_id' => $doc->id,
            'ai_provider' => 'gemini',
            'ai_model' => 'gemini-2.0-flash',
            'proposed_title' => 'Bad proposal',
            'proposed_steps' => ['Step 1'],
            'proposed_expected_result' => 'Result',
            'proposed_script' => 'test()',
            'status' => 'pending_review',
            'version' => 1,
        ]);

        $this->actingAs($member)->postJson("/api/proposals/{$proposal->id}/reject", [
            'rejection_reason' => 'Doc needs clearer validation rules',
        ])->assertOk()->assertJsonPath('proposal.status', 'rejected');

        Queue::assertNothingPushed();
    }

    public function test_run_allows_allowlisted_localhost_and_staging_urls_and_rejects_unlisted_url(): void
    {
        config(['services.ci.staging_urls' => ['http://localhost:3000', 'https://staging.sc-frontend.example.com']]);

        $member = User::factory()->create(['role' => User::ROLE_MEMBER]);
        $component = Component::create([
            'name' => 'Dashboard',
            'route' => '/',
            'description' => 'Home',
        ]);

        TestCaseModel::create([
            'component_id' => $component->id,
            'title' => 'Loads home',
            'steps' => ['Open /'],
            'expected_result' => 'Visible',
            'status' => 'approved',
            'approved_by' => $member->id,
            'approved_at' => now(),
        ]);

        $this->actingAs($member)->postJson("/api/components/{$component->id}/runs", [
            'browsers' => ['chromium'],
            'target_url' => 'https://unlisted.example.com',
        ])->assertStatus(422);

        $this->actingAs($member)->postJson("/api/components/{$component->id}/runs", [
            'browsers' => ['chromium'],
            'target_url' => 'http://localhost:3000',
        ])->assertCreated()
            ->assertJsonPath('data.target_url', 'http://localhost:3000');

        $this->actingAs($member)->postJson("/api/components/{$component->id}/runs", [
            'browsers' => ['chromium', 'firefox'],
            'target_url' => 'https://staging.sc-frontend.example.com',
        ])->assertCreated()
            ->assertJsonPath('data.browsers', ['chromium', 'firefox']);
    }

    public function test_jira_bug_creation_is_idempotent_for_failed_result(): void
    {
        $member = User::factory()->create(['role' => User::ROLE_MEMBER]);
        $component = Component::create([
            'name' => 'Cart',
            'route' => '/cart',
            'description' => 'Shopping cart',
        ]);
        $run = TestRun::create([
            'component_id' => $component->id,
            'browsers' => ['chromium'],
            'target_url' => 'https://staging.sc-frontend.example.com',
            'status' => 'failed',
            'passed_count' => 0,
            'failed_count' => 1,
        ]);
        $result = TestRunResult::create([
            'test_run_id' => $run->id,
            'browser' => 'chromium',
            'title' => 'Adds item to cart',
            'status' => 'failed',
            'failed_step' => 'Click add button',
            'error_message' => 'Timeout waiting for cart badge',
        ]);

        $first = $this->actingAs($member)->postJson("/api/run-results/{$result->id}/jira-bug");
        $first->assertCreated();
        $jiraKey = $first->json('data.jira_key');

        $second = $this->actingAs($member)->postJson("/api/run-results/{$result->id}/jira-bug");
        $second->assertCreated()->assertJsonPath('data.jira_key', $jiraKey);
    }

    public function test_stats_returns_extended_dashboard_analytics(): void
    {
        $viewer = User::factory()->create(['role' => User::ROLE_VIEWER]);

        $this->actingAs($viewer)->getJson('/api/stats')
            ->assertOk()
            ->assertJsonStructure([
                'components_count',
                'test_cases_count',
                'pending_reviews_count',
                'pass_rate_trend',
                'failures_by_component',
                'flaky_tests',
                'missing_or_outdated_components',
            ]);
    }

    public function test_local_playwright_runner_executes_all_approved_test_cases_and_stores_screenshots(): void
    {
        Storage::fake('local');

        $tmpE2eDir = storage_path('framework/testing/e2e-runner-'.uniqid());
        File::ensureDirectoryExists($tmpE2eDir.DIRECTORY_SEPARATOR.'tests');

        $fakePngPath = $tmpE2eDir.DIRECTORY_SEPARATOR.'fake-screenshot.png';
        file_put_contents($fakePngPath, 'fake-png-bytes');

        config([
            'services.playwright.runner' => 'local',
            'services.playwright.e2e_dir' => $tmpE2eDir,
            'filesystems.uploads_disk' => 'local',
        ]);

        $member = User::factory()->create(['role' => User::ROLE_MEMBER]);
        $component = Component::create([
            'name' => 'Login Form',
            'route' => '/login',
            'description' => 'Auth form',
        ]);

        $cases = collect([
            'Log in with valid email and password',
            'Reject login with invalid password',
            'Validate required email and password fields',
        ])->map(fn (string $title) => TestCaseModel::create([
            'component_id' => $component->id,
            'title' => $title,
            'steps' => ['Navigate to /login'],
            'expected_result' => 'Visible',
            'status' => 'approved',
            'approved_by' => $member->id,
            'approved_at' => now(),
        ]));

        // Draft case should NOT be executed
        TestCaseModel::create([
            'component_id' => $component->id,
            'title' => 'Draft case',
            'steps' => ['Navigate to /login'],
            'expected_result' => 'Draft',
            'status' => 'draft',
        ]);

        $run = TestRun::create([
            'component_id' => $component->id,
            'browsers' => ['chromium'],
            'target_url' => 'http://localhost:3001',
            'triggered_by' => $member->id,
            'status' => 'queued',
            'passed_count' => 0,
            'failed_count' => 0,
        ]);

        $generatedDir = $tmpE2eDir.DIRECTORY_SEPARATOR.'tests'.DIRECTORY_SEPARATOR.'.generated'.DIRECTORY_SEPARATOR."run-{$run->id}";
        $observedSpecCount = 0;

        Process::fake(function () use ($cases, $run, $generatedDir, $fakePngPath, &$observedSpecCount) {
            $observedSpecCount = count(glob($generatedDir.DIRECTORY_SEPARATOR.'tc-*.spec.ts') ?: []);

            $suites = $cases->map(fn (TestCaseModel $tc) => [
                'title' => ".generated/run-{$run->id}/tc-{$tc->id}.spec.ts",
                'file' => ".generated/run-{$run->id}/tc-{$tc->id}.spec.ts",
                'specs' => [[
                    'title' => $tc->title,
                    'tests' => [[
                        'projectName' => 'chromium',
                        'status' => 'expected',
                        'results' => [[
                            'status' => 'passed',
                            'duration' => 420,
                            'attachments' => [[
                                'name' => 'screenshot',
                                'contentType' => 'image/png',
                                'path' => $fakePngPath,
                            ]],
                        ]],
                    ]],
                ]],
            ])->values()->all();

            return Process::result(output: json_encode(['suites' => $suites]));
        });

        try {
            (new RunTestsJob($run))->handle();

            $run->refresh()->load(['results.artifacts', 'artifacts']);

            $this->assertSame(3, $observedSpecCount);
            $this->assertSame('passed', $run->status);
            $this->assertSame(3, $run->passed_count);
            $this->assertSame(0, $run->failed_count);
            $this->assertCount(3, $run->results);
            $this->assertCount(3, $run->artifacts);
            $this->assertEqualsCanonicalizing(
                $cases->pluck('id')->all(),
                $run->results->pluck('test_case_id')->all()
            );
            $this->assertEqualsCanonicalizing(
                $cases->pluck('title')->all(),
                $run->results->pluck('title')->all()
            );
            $this->assertDirectoryDoesNotExist($generatedDir);
        } finally {
            File::deleteDirectory($tmpE2eDir);
        }
    }

    public function test_step_compiler_translates_test_case_steps_into_playwright_actions(): void
    {
        $component = Component::create([
            'name' => 'Login Form',
            'route' => '/login',
            'description' => 'Auth form',
        ]);

        $validCase = TestCaseModel::create([
            'component_id' => $component->id,
            'title' => 'Log in with valid email and password',
            'steps' => [
                'Navigate to /login.',
                'Enter a registered email address and the matching password.',
                'Click the Sign In button.',
            ],
            'expected_result' => 'User is authenticated and redirected to /dashboard.',
            'status' => 'approved',
        ]);

        $invalidPassCase = TestCaseModel::create([
            'component_id' => $component->id,
            'title' => 'Reject login with invalid password',
            'steps' => [
                'Navigate to /login.',
                'Enter a registered email address and an incorrect password.',
                'Click the Sign In button.',
            ],
            'expected_result' => 'An invalid credentials error message is displayed and the user remains on /login.',
            'status' => 'approved',
        ]);

        $emptyCase = TestCaseModel::create([
            'component_id' => $component->id,
            'title' => 'Validate required email and password fields',
            'steps' => [
                'Navigate to /login.',
                'Leave both email and password fields empty.',
                'Click the Sign In button.',
            ],
            'expected_result' => 'Inline validation messages appear under both email and password fields.',
            'status' => 'approved',
        ]);

        $compiler = new PlaywrightStepCompiler;

        $validSpec = $compiler->compile($validCase->load('component'));
        $this->assertStringContainsString('E2E_TEST_USER_EMAIL', $validSpec);
        $this->assertStringContainsString('E2E_TEST_USER_PASSWORD', $validSpec);
        $this->assertStringContainsString('/Sign In/i', $validSpec);
        $this->assertStringContainsString('url.pathname.includes("/dashboard")', $validSpec);

        $invalidSpec = $compiler->compile($invalidPassCase->load('component'));
        $this->assertStringContainsString("'WrongPassword!123'", $invalidSpec);
        $this->assertStringContainsString('toHaveURL(/\/login/i)', $invalidSpec);
        $this->assertStringContainsString('toBeVisible', $invalidSpec);

        $emptySpec = $compiler->compile($emptyCase->load('component'));
        $this->assertStringContainsString(".fill('')", $emptySpec);
        $this->assertStringContainsString('input:invalid', $emptySpec);
    }

    public function test_step_compiler_translates_test_case_steps_into_playwright_actions(): void
    {
        $component = Component::create([
            'name' => 'Login Form',
            'route' => '/login',
            'description' => 'Auth form',
        ]);

        $validCase = TestCaseModel::create([
            'component_id' => $component->id,
            'title' => 'Log in with valid email and password',
            'steps' => [
                'Navigate to /login.',
                'Enter a registered email address and the matching password.',
                'Click the Sign In button.',
            ],
            'expected_result' => 'User is authenticated and redirected to /dashboard.',
            'status' => 'approved',
        ]);

        $invalidPassCase = TestCaseModel::create([
            'component_id' => $component->id,
            'title' => 'Reject login with invalid password',
            'steps' => [
                'Navigate to /login.',
                'Enter a registered email address and an incorrect password.',
                'Click the Sign In button.',
            ],
            'expected_result' => 'An invalid credentials error message is displayed and the user remains on /login.',
            'status' => 'approved',
        ]);

        $emptyCase = TestCaseModel::create([
            'component_id' => $component->id,
            'title' => 'Validate required email and password fields',
            'steps' => [
                'Navigate to /login.',
                'Leave both email and password fields empty.',
                'Click the Sign In button.',
            ],
            'expected_result' => 'Inline validation messages appear under both email and password fields.',
            'status' => 'approved',
        ]);

        $compiler = new \App\Services\PlaywrightStepCompiler;

        $validSpec = $compiler->compile($validCase->load('component'));
        $this->assertStringContainsString('E2E_TEST_USER_EMAIL', $validSpec);
        $this->assertStringContainsString('E2E_TEST_USER_PASSWORD', $validSpec);
        $this->assertStringContainsString('/Sign In/i', $validSpec);
        $this->assertStringContainsString("url.pathname.includes(\"/dashboard\")", $validSpec);

        $invalidSpec = $compiler->compile($invalidPassCase->load('component'));
        $this->assertStringContainsString("'WrongPassword!123'", $invalidSpec);
        $this->assertStringContainsString('toHaveURL(/\/login/i)', $invalidSpec);
        $this->assertStringContainsString('toBeVisible', $invalidSpec);

        $emptySpec = $compiler->compile($emptyCase->load('component'));
        $this->assertStringContainsString(".fill('')", $emptySpec);
        $this->assertStringContainsString('input:invalid', $emptySpec);
    }
}
