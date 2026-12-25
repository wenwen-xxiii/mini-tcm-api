<?php

namespace App\Http\Controllers;

use App\Models\Component;
use App\Models\TestCase;
use App\Models\TestRun;
use Illuminate\Http\JsonResponse;

class StatsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $testCasesByStatus = TestCase::query()
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        $testRunsByStatus = TestRun::query()
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        return response()->json([
            'components_count' => Component::count(),
            'test_cases_count' => TestCase::count(),
            'test_cases_by_status' => [
                'draft' => (int) ($testCasesByStatus['draft'] ?? 0),
                'approved' => (int) ($testCasesByStatus['approved'] ?? 0),
                'rejected' => (int) ($testCasesByStatus['rejected'] ?? 0),
            ],
            'test_runs_count' => TestRun::count(),
            'test_runs_by_status' => [
                'queued' => (int) ($testRunsByStatus['queued'] ?? 0),
                'running' => (int) ($testRunsByStatus['running'] ?? 0),
                'passed' => (int) ($testRunsByStatus['passed'] ?? 0),
                'failed' => (int) ($testRunsByStatus['failed'] ?? 0),
            ],
            'total_passed' => (int) TestRun::sum('passed_count'),
            'total_failed' => (int) TestRun::sum('failed_count'),
        ]);
    }
}
