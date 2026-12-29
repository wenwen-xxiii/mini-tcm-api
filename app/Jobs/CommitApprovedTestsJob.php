<?php

namespace App\Jobs;

use App\Models\GitSyncRecord;
use App\Services\GitHubPrService;
use App\Services\SecretRedactor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class CommitApprovedTestsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(public GitSyncRecord $gitSyncRecord) {}

    public function handle(GitHubPrService $gitHubPrService): void
    {
        $record = $this->gitSyncRecord->fresh(['component', 'testCase']);
        if (! $record || ! $record->testCase) {
            return;
        }

        // Enforce mandatory human approval gate invariant
        if ($record->testCase->status !== 'approved' || $record->testCase->approved_by === null) {
            $record->update([
                'status' => 'failed',
                'error_message' => 'Cannot commit unapproved test case.',
            ]);

            throw new RuntimeException('Human approval gate violation: test case is not approved.');
        }

        try {
            $result = $gitHubPrService->syncApprovedTestCase($record, $record->testCase);

            $record->update([
                'commit_sha' => $result['commit_sha'],
                'pr_number' => $result['pr_number'],
                'pr_url' => $result['pr_url'],
                'status' => $result['status'],
                'error_message' => null,
            ]);
        } catch (Throwable $e) {
            $record->update([
                'status' => 'failed',
                'error_message' => SecretRedactor::redact($e->getMessage()),
            ]);

            throw $e;
        }
    }
}
