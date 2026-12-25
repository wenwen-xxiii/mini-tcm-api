<?php

namespace App\Jobs;

use App\Models\TestRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunTestsJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public TestRun $testRun) {}

    public function handle(): void
    {
        $this->testRun->update([
            'status' => 'running',
            'started_at' => now(),
        ]);

        $approvedCount = $this->testRun->component
            ->testCases()
            ->where('status', 'approved')
            ->count();

        $passed = 0;
        $failed = 0;

        for ($i = 0; $i < $approvedCount; $i++) {
            sleep(1);

            if (random_int(1, 100) <= 90) {
                $passed++;
            } else {
                $failed++;
            }
        }

        $this->testRun->update([
            'status' => $failed > 0 ? 'failed' : 'passed',
            'passed_count' => $passed,
            'failed_count' => $failed,
            'finished_at' => now(),
        ]);
    }
}
