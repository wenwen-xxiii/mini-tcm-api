<?php

namespace App\Jobs;

use App\Models\TestRunResult;
use App\Services\JiraService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class FileJiraBugJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public TestRunResult $result,
        public ?int $userId = null,
        public string $filingMode = 'auto',
    ) {}

    public function handle(JiraService $jiraService): void
    {
        $jiraService->createBugForResult($this->result, $this->userId, $this->filingMode);
    }
}
