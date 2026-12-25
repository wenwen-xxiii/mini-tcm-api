<?php

namespace App\Http\Controllers;

use App\Http\Resources\TestRunResource;
use App\Jobs\RunTestsJob;
use App\Models\Component;
use App\Models\TestRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TestRunController extends Controller
{
    public function index(Component $component): AnonymousResourceCollection
    {
        $runs = $component->testRuns()->latest()->get();

        return TestRunResource::collection($runs);
    }

    public function store(Component $component): JsonResponse
    {
        $run = $component->testRuns()->create([
            'status' => 'queued',
            'passed_count' => 0,
            'failed_count' => 0,
            'started_at' => null,
            'finished_at' => null,
        ]);

        RunTestsJob::dispatch($run);

        return (new TestRunResource($run))
            ->response()
            ->setStatusCode(201);
    }

    public function show(TestRun $run): TestRunResource
    {
        return new TestRunResource($run);
    }
}
