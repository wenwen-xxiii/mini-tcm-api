<?php

namespace App\Http\Controllers;

use App\Models\Component;
use App\Models\TestCase;
use App\Models\TestCaseProposal;
use App\Models\TestRun;
use App\Models\TestRunResult;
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

        // Pass rate trend over last 14 days (grouped in PHP for Postgres + SQLite portability)
        $recentRuns = TestRun::query()
            ->where('created_at', '>=', now()->subDays(14))
            ->whereIn('status', ['passed', 'failed'])
            ->orderBy('created_at')
            ->get(['created_at', 'passed_count', 'failed_count']);

        $passRateTrend = $recentRuns
            ->groupBy(fn (TestRun $run) => $run->created_at->format('Y-m-d'))
            ->map(function ($runs, string $date) {
                $passed = (int) $runs->sum('passed_count');
                $failed = (int) $runs->sum('failed_count');
                $total = $passed + $failed;

                return [
                    'date' => $date,
                    'passed' => $passed,
                    'failed' => $failed,
                    'pass_rate' => $total > 0 ? round(($passed / $total) * 100, 1) : 100.0,
                ];
            })
            ->values();

        // Failures per component
        $failuresByComponent = Component::query()
            ->withSum('testRuns as failed_total', 'failed_count')
            ->get(['id', 'name', 'route'])
            ->filter(fn (Component $c) => (int) ($c->failed_total ?? 0) > 0)
            ->sortByDesc('failed_total')
            ->take(10)
            ->map(fn (Component $c) => [
                'component_id' => $c->id,
                'name' => $c->name,
                'route' => $c->route,
                'failed_count' => (int) $c->failed_total,
            ])
            ->values();

        // Flaky tests (either marked flaky or exhibiting both passed and failed in recent results)
        $recentResults = TestRunResult::query()
            ->whereNotNull('test_case_id')
            ->where('created_at', '>=', now()->subDays(14))
            ->get(['test_case_id', 'title', 'status', 'browser']);

        $flakyTests = $recentResults
            ->groupBy('test_case_id')
            ->map(function ($rows, $testCaseId) {
                $statuses = $rows->pluck('status')->unique()->all();
                $flakyHits = $rows->where('status', 'flaky')->count();
                $isFlaky = $flakyHits > 0 || (in_array('passed', $statuses, true) && in_array('failed', $statuses, true));

                if (! $isFlaky) {
                    return null;
                }

                return [
                    'test_case_id' => (int) $testCaseId,
                    'title' => (string) $rows->first()->title,
                    'runs_count' => $rows->count(),
                    'failed_count' => $rows->where('status', 'failed')->count(),
                    'flaky_count' => $flakyHits,
                ];
            })
            ->filter()
            ->sortByDesc('failed_count')
            ->take(10)
            ->values();

        // Components with missing or outdated tests
        $missingOrOutdated = Component::with(['currentDoc', 'testCases:id,component_id,status,approved_at'])
            ->get()
            ->map(function (Component $component) {
                $approved = $component->testCases->where('status', 'approved');
                $reason = null;

                if (! $component->currentDoc) {
                    $reason = 'missing_doc';
                } elseif ($approved->isEmpty()) {
                    $reason = 'missing_tests';
                } else {
                    $latestApprovedAt = $approved->max('approved_at');
                    if (! $latestApprovedAt || $component->currentDoc->created_at->gt($latestApprovedAt)) {
                        $reason = 'outdated_tests';
                    }
                }

                if ($reason === null) {
                    return null;
                }

                return [
                    'component_id' => $component->id,
                    'name' => $component->name,
                    'route' => $component->route,
                    'reason' => $reason,
                ];
            })
            ->filter()
            ->values();

        return response()->json([
            'components_count' => Component::count(),
            'test_cases_count' => TestCase::count(),
            'pending_reviews_count' => TestCaseProposal::where('status', 'pending_review')->count(),
            'test_cases_by_status' => [
                'draft' => (int) ($testCasesByStatus['draft'] ?? 0),
                'pending_review' => (int) ($testCasesByStatus['pending_review'] ?? 0),
                'approved' => (int) ($testCasesByStatus['approved'] ?? 0),
                'rejected' => (int) ($testCasesByStatus['rejected'] ?? 0),
                'outdated' => (int) ($testCasesByStatus['outdated'] ?? 0),
            ],
            'test_runs_count' => TestRun::count(),
            'test_runs_by_status' => [
                'queued' => (int) ($testRunsByStatus['queued'] ?? 0),
                'running' => (int) ($testRunsByStatus['running'] ?? 0),
                'passed' => (int) ($testRunsByStatus['passed'] ?? 0),
                'failed' => (int) ($testRunsByStatus['failed'] ?? 0),
                'errored' => (int) ($testRunsByStatus['errored'] ?? 0),
            ],
            'total_passed' => (int) TestRun::sum('passed_count'),
            'total_failed' => (int) TestRun::sum('failed_count'),
            'total_flaky' => (int) TestRun::sum('flaky_count'),
            'pass_rate_trend' => $passRateTrend,
            'failures_by_component' => $failuresByComponent,
            'flaky_tests' => $flakyTests,
            'missing_or_outdated_components' => $missingOrOutdated,
        ]);
    }
}
