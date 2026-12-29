<?php

namespace App\Services\Ai;

use App\Models\Component;
use App\Models\ComponentDoc;
use App\Models\TestCase;
use Illuminate\Support\Collection;

class DeterministicFallbackGenerator
{
    /**
     * Generates deterministic structured Playwright proposals when no live AI API key
     * is configured in local dev/testing so the full review & PR workflow can be exercised.
     *
     * @param  Collection<int, TestCase>  $affectedTestCases
     * @return array<int, array{
     *   target_test_case_id: int|null,
     *   title: string,
     *   steps: array<int, string>,
     *   expected_result: string,
     *   playwright_script: string
     * }>
     */
    public function generate(Component $component, ComponentDoc $doc, Collection $affectedTestCases): array
    {
        $frontmatter = $doc->frontmatter ?? [];
        $route = (string) ($frontmatter['route'] ?? $component->route);
        $testIds = is_array($frontmatter['test_ids'] ?? null) ? $frontmatter['test_ids'] : ['root'];
        $firstTestId = (string) ($testIds[0] ?? 'root');

        $proposals = [];

        if ($affectedTestCases->isNotEmpty()) {
            /** @var TestCase $target */
            $target = $affectedTestCases->first();
            $proposals[] = [
                'target_test_case_id' => $target->id,
                'title' => $target->title,
                'steps' => array_values(array_unique(array_merge(
                    $target->steps,
                    ["Verify updated doc v{$doc->version} behavior on {$route} using data-testid=\"{$firstTestId}\""]
                ))),
                'expected_result' => $target->expected_result." (Aligned with doc v{$doc->version})",
                'playwright_script' => $this->buildScript($component->name, $route, $testIds, $target->title, $doc->version),
            ];
        }

        $title = "{$component->name} renders and validates spec v{$doc->version}";
        $proposals[] = [
            'target_test_case_id' => null,
            'title' => $title,
            'steps' => [
                "Navigate to {$route}",
                "Locate primary element [data-testid=\"{$firstTestId}\"]",
                'Verify documented inputs, validations, and expected states',
            ],
            'expected_result' => "All documented states and validations for {$component->name} (doc v{$doc->version}) behave as specified.",
            'playwright_script' => $this->buildScript($component->name, $route, $testIds, $title, $doc->version),
        ];

        return $proposals;
    }

    /**
     * @param  array<int, mixed>  $testIds
     */
    private function buildScript(string $componentName, string $route, array $testIds, string $title, int $version): string
    {
        $assertions = collect($testIds)
            ->take(5)
            ->map(fn ($id) => "  await expect(page.getByTestId('".addslashes((string) $id)."')).toBeVisible();")
            ->implode("\n");

        $escapedTitle = addslashes($title);
        $escapedRoute = addslashes($route);

        return <<<TS
import { test, expect } from '@playwright/test';

// Auto-generated from {$componentName} doc v{$version} (awaiting human approval)
test('{$escapedTitle}', async ({ page }) => {
  await page.goto('{$escapedRoute}');
{$assertions}
});
TS;
    }
}
