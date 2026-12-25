<?php

namespace App\Jobs;

use App\Models\TestRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class RunTestsJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public TestRun $testRun)
    {
    }

    public function handle(): void
    {
        $this->testRun->update([
            'status' => 'running',
            'started_at' => now(),
        ]);

        $approvedCases = $this->testRun->component
            ->testCases()
            ->where('status', 'approved')
            ->get();

        $passed = 0;
        $failed = 0;
        $results = [];
        $cacheKey = "test_run:{$this->testRun->id}:results";

        Cache::put($cacheKey, $results, now()->addDay());

        foreach ($approvedCases as $testCase) {
            sleep(1);

            $didPass = random_int(1, 100) <= 90;

            if ($didPass) {
                $passed++;
            } else {
                $failed++;
            }

            $results[] = [
                'test_case_id' => $testCase->id,
                'title' => $testCase->title,
                'status' => $didPass ? 'passed' : 'failed',
            ];

            Cache::put($cacheKey, $results, now()->addDay());
        }

        $this->testRun->update([
            'status' => $failed > 0 ? 'failed' : 'passed',
            'passed_count' => $passed,
            'failed_count' => $failed,
            'finished_at' => now(),
        ]);
    }
}
