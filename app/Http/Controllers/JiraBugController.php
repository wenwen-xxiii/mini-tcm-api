<?php

namespace App\Http\Controllers;

use App\Http\Resources\JiraIssueResource;
use App\Models\TestRunResult;
use App\Services\JiraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JiraBugController extends Controller
{
    public function store(Request $request, TestRunResult $result, JiraService $jiraService): JsonResponse
    {
        $validated = $request->validate([
            'summary' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        $issue = $jiraService->createBugForResult(
            result: $result,
            userId: $request->user()?->id,
            filingMode: 'manual',
            customSummary: $validated['summary'] ?? null,
            customDescription: $validated['description'] ?? null,
        );

        return (new JiraIssueResource($issue))
            ->response()
            ->setStatusCode(201);
    }
}
