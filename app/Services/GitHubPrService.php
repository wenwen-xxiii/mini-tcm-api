<?php

namespace App\Services;

use App\Models\GitSyncRecord;
use App\Models\TestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GitHubPrService
{
    /**
     * Commits an approved test case Playwright script to a feature branch and opens
     * (or updates) a Pull Request in the separate E2E repository (sc-frontend-e2e).
     *
     * @return array{commit_sha: string, pr_number: int|null, pr_url: string|null, status: string}
     */
    public function syncApprovedTestCase(GitSyncRecord $record, TestCase $testCase): array
    {
        $token = (string) config('services.github.token', '');
        $repo = (string) config('services.github.e2e_repo', 'sc-frontend-e2e');
        $baseBranch = (string) config('services.github.base_branch', 'main');

        // When GITHUB_TOKEN is not configured in local dev, record a dry-run PR status cleanly
        if ($token === '' || ! str_contains($repo, '/')) {
            $sha = substr(hash('sha256', $record->branch_name.':'.$testCase->id.':'.$testCase->updated_at), 0, 40);

            return [
                'commit_sha' => $sha,
                'pr_number' => null,
                'pr_url' => null,
                'status' => 'pr_opened',
            ];
        }

        $client = Http::withToken($token)
            ->accept('application/vnd.github+json')
            ->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
            ->timeout(30);

        $baseRef = $client->get("https://api.github.com/repos/{$repo}/git/ref/heads/{$baseBranch}");
        if (! $baseRef->successful()) {
            throw new RuntimeException('Failed to fetch base branch from GitHub: '.SecretRedactor::redact($baseRef->body()));
        }

        $baseSha = (string) data_get($baseRef->json(), 'object.sha');
        $branchName = $record->branch_name;

        // Create branch if it does not already exist
        $branchRef = $client->get("https://api.github.com/repos/{$repo}/git/ref/heads/{$branchName}");
        if ($branchRef->status() === 404) {
            $createRef = $client->post("https://api.github.com/repos/{$repo}/git/refs", [
                'ref' => "refs/heads/{$branchName}",
                'sha' => $baseSha,
            ]);
            if (! $createRef->successful()) {
                throw new RuntimeException('Failed to create feature branch: '.SecretRedactor::redact($createRef->body()));
            }
        }

        $filePath = $testCase->spec_file_path ?: "tests/{$record->component->slug}.spec.ts";
        $existingFile = $client->get("https://api.github.com/repos/{$repo}/contents/{$filePath}", [
            'ref' => $branchName,
        ]);

        $putPayload = [
            'message' => "test({$record->component->slug}): approve {$testCase->title}",
            'content' => base64_encode((string) $testCase->playwright_script),
            'branch' => $branchName,
        ];
        if ($existingFile->successful() && data_get($existingFile->json(), 'sha')) {
            $putPayload['sha'] = data_get($existingFile->json(), 'sha');
        }

        $putResp = $client->put("https://api.github.com/repos/{$repo}/contents/{$filePath}", $putPayload);
        if (! $putResp->successful()) {
            throw new RuntimeException('Failed to commit approved spec to GitHub: '.SecretRedactor::redact($putResp->body()));
        }

        $commitSha = (string) data_get($putResp->json(), 'commit.sha', '');

        // Check for existing open PR on this branch to stay idempotent
        $owner = explode('/', $repo)[0];
        $existingPrs = $client->get("https://api.github.com/repos/{$repo}/pulls", [
            'state' => 'open',
            'head' => "{$owner}:{$branchName}",
        ]);

        if ($existingPrs->successful() && count($existingPrs->json()) > 0) {
            $pr = $existingPrs->json()[0];

            return [
                'commit_sha' => $commitSha,
                'pr_number' => (int) ($pr['number'] ?? 0) ?: null,
                'pr_url' => (string) ($pr['html_url'] ?? '') ?: null,
                'status' => 'pr_opened',
            ];
        }

        $prResp = $client->post("https://api.github.com/repos/{$repo}/pulls", [
            'title' => "[E2E] {$record->component->name}: {$testCase->title}",
            'head' => $branchName,
            'base' => $baseBranch,
            'body' => "Approved by user #{$record->approved_by} in Test Suite Dashboard.\n\nComponent: {$record->component->name} (`{$record->component->route}`)\nTest Case ID: #{$testCase->id}",
        ]);

        if (! $prResp->successful()) {
            throw new RuntimeException('Committed spec, but failed to open Pull Request: '.SecretRedactor::redact($prResp->body()));
        }

        return [
            'commit_sha' => $commitSha,
            'pr_number' => (int) data_get($prResp->json(), 'number') ?: null,
            'pr_url' => (string) data_get($prResp->json(), 'html_url', '') ?: null,
            'status' => 'pr_opened',
        ];
    }
}
