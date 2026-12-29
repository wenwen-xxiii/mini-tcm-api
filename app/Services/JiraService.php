<?php

namespace App\Services;

use App\Models\JiraIssue;
use App\Models\TestRunResult;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class JiraService
{
    /**
     * File a standard Jira Bug issue (Jira Cloud REST API v3) linked to a failing test run result.
     */
    public function createBugForResult(
        TestRunResult $result,
        ?int $userId = null,
        string $filingMode = 'manual',
        ?string $customSummary = null,
        ?string $customDescription = null,
    ): JiraIssue {
        // Deduplication guard: return existing issue if already filed for this result
        $existing = JiraIssue::where('test_run_result_id', $result->id)->first();
        if ($existing) {
            return $existing;
        }

        $baseUrl = rtrim((string) config('services.jira.base_url', ''), '/');
        $email = (string) config('services.jira.user_email', '');
        $token = (string) config('services.jira.api_token', '');
        $projectKey = (string) config('services.jira.project_key', 'QA');

        $summary = $customSummary ?: "[E2E Failure] {$result->title} ({$result->browser})";
        $descriptionText = $customDescription ?: implode("\n", array_filter([
            "Test Run ID: #{$result->test_run_id}",
            "Browser: {$result->browser}",
            $result->failed_step ? "Failed Step: {$result->failed_step}" : null,
            $result->error_message ? "Error: {$result->error_message}" : null,
        ]));

        if ($baseUrl === '' || $email === '' || $token === '') {
            // Local dev fallback when Jira credentials are not configured yet
            $syntheticKey = "{$projectKey}-".(1000 + $result->id);

            return JiraIssue::create([
                'test_run_result_id' => $result->id,
                'test_case_id' => $result->test_case_id,
                'jira_key' => $syntheticKey,
                'jira_url' => "https://jira.example.invalid/browse/{$syntheticKey}",
                'summary' => mb_substr($summary, 0, 255),
                'filing_mode' => $filingMode,
                'created_by' => $userId,
            ]);
        }

        $response = Http::withBasicAuth($email, $token)
            ->acceptJson()
            ->timeout(25)
            ->post("{$baseUrl}/rest/api/3/issue", [
                'fields' => [
                    'project' => ['key' => $projectKey],
                    'summary' => mb_substr($summary, 0, 255),
                    'issuetype' => ['name' => 'Bug'],
                    'description' => [
                        'type' => 'doc',
                        'version' => 1,
                        'content' => [
                            [
                                'type' => 'paragraph',
                                'content' => [
                                    ['type' => 'text', 'text' => $descriptionText],
                                ],
                            ],
                        ],
                    ],
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException(
                'Jira API error ('.$response->status().'): '.SecretRedactor::redact($response->body())
            );
        }

        $jiraKey = (string) data_get($response->json(), 'key');

        return JiraIssue::create([
            'test_run_result_id' => $result->id,
            'test_case_id' => $result->test_case_id,
            'jira_key' => $jiraKey,
            'jira_url' => "{$baseUrl}/browse/{$jiraKey}",
            'summary' => mb_substr($summary, 0, 255),
            'filing_mode' => $filingMode,
            'created_by' => $userId,
        ]);
    }
}
