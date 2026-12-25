<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTestCaseRequest;
use App\Http\Requests\UpdateTestCaseRequest;
use App\Http\Resources\TestCaseResource;
use App\Models\Component;
use App\Models\TestCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class TestCaseController extends Controller
{
    public function index(Request $request, Component $component): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['sometimes', Rule::in(['draft', 'approved', 'rejected'])],
        ]);

        $testCases = $component->testCases()
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest()
            ->get();

        return TestCaseResource::collection($testCases);
    }

    public function store(StoreTestCaseRequest $request, Component $component): JsonResponse
    {
        $testCase = $component->testCases()->create($request->validated());

        return (new TestCaseResource($testCase))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateTestCaseRequest $request, TestCase $testCase): TestCaseResource
    {
        $testCase->update($request->validated());

        return new TestCaseResource($testCase);
    }

    public function destroy(TestCase $testCase): Response
    {
        $testCase->delete();

        return response()->noContent();
    }
}
