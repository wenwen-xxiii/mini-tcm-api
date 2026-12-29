<?php

namespace App\Services;

use App\Models\TestCase;

class PlaywrightStepCompiler
{
    public function compile(TestCase $testCase): string
    {
        $script = trim((string) $testCase->playwright_script);
        if ($script !== '') {
            if (! str_contains($script, '@playwright/test')) {
                return "import { test, expect } from '@playwright/test';\n\n{$script}\n";
            }

            return $script."\n";
        }

        $route = $testCase->component?->route ?: '/';
        $titleLiteral = $this->jsString($testCase->title ?: 'Approved test case');
        $routeLiteral = $this->jsString($route);

        $steps = is_array($testCase->steps) ? $testCase->steps : [];
        $bodyLines = [];
        $hasNavigated = false;

        foreach ($steps as $index => $rawStep) {
            $step = trim((string) $rawStep);
            if ($step === '') {
                continue;
            }

            $stepCode = $this->compileStep($step, $hasNavigated);
            if ($stepCode === null) {
                continue;
            }

            if (! $hasNavigated && ! $this->isPreNavigationStep($step)) {
                $bodyLines[] = "  await page.goto({$routeLiteral}, { waitUntil: 'domcontentloaded' });";
                $bodyLines[] = "  await page.waitForLoadState('networkidle').catch(() => {});";
                $hasNavigated = true;
            }

            $stepLabel = $this->jsString('Step '.($index + 1).': '.$step);
            $indented = implode("\n", array_map(fn (string $line) => '    '.$line, $stepCode));
            $bodyLines[] = "  await test.step({$stepLabel}, async () => {\n{$indented}\n  });";
        }

        if (! $hasNavigated) {
            $bodyLines[] = "  await page.goto({$routeLiteral}, { waitUntil: 'domcontentloaded' });";
            $bodyLines[] = "  await page.waitForLoadState('networkidle').catch(() => {});";
        }

        $expectedLines = $this->compileExpectedResult((string) $testCase->expected_result);
        $expectedLabel = $this->jsString('Verify expected result: '.($testCase->expected_result ?: 'Page renders'));
        $indentedExpected = implode("\n", array_map(fn (string $line) => '    '.$line, $expectedLines));
        $bodyLines[] = "  await test.step({$expectedLabel}, async () => {\n{$indentedExpected}\n  });";

        $body = implode("\n\n", $bodyLines);

        return <<<TS
import { test, expect } from '@playwright/test';

test({$titleLiteral}, async ({ page }) => {
{$body}
});
TS;
    }

    /**
     * @return array<int, string>|null
     */
    private function compileStep(string $step, bool &$hasNavigated): ?array
    {
        $lines = [];

        if (preg_match('/clear.*(?:cookie|local\s*storage|session)/i', $step)) {
            $lines[] = 'await page.context().clearCookies();';
            $lines[] = 'await page.evaluate(() => { window.localStorage.clear(); window.sessionStorage.clear(); }).catch(() => {});';

            return $lines;
        }

        if (preg_match('/resize.*(\d{3,4})\s*px/i', $step, $m)) {
            $width = (int) $m[1];
            $lines[] = "await page.setViewportSize({ width: {$width}, height: 812 });";

            return $lines;
        }

        if (preg_match('/(?:navigate|go|open|visit)(?:\s+directly)?(?:\s+to)?\s+(\/[a-zA-Z0-9_\-\/\?=&]*)/i', $step, $m)) {
            $path = rtrim($m[1], '.,;');
            $pathLiteral = $this->jsString($path !== '' ? $path : '/');
            $lines[] = "await page.goto({$pathLiteral}, { waitUntil: 'domcontentloaded' });";
            $lines[] = "await page.waitForLoadState('networkidle').catch(() => {});";
            $hasNavigated = true;

            return $lines;
        }

        if (preg_match('/leave.*empty|clear.*field/i', $step)) {
            $mentionsEmail = (bool) preg_match('/\bemail\b/i', $step);
            $mentionsPassword = (bool) preg_match('/\bpassword\b/i', $step);

            if ($mentionsEmail || (! $mentionsEmail && ! $mentionsPassword)) {
                $lines[] = "const emailInput = page.locator('input[type=\"email\"], input[name*=\"email\" i], input[id*=\"email\" i], input[placeholder*=\"email\" i]').first();";
                $lines[] = "if (await emailInput.count()) { await emailInput.fill(''); }";
            }

            if ($mentionsPassword || (! $mentionsEmail && ! $mentionsPassword)) {
                $lines[] = "const passwordInput = page.locator('input[type=\"password\"], input[name*=\"password\" i], input[id*=\"password\" i]').first();";
                $lines[] = "if (await passwordInput.count()) { await passwordInput.fill(''); }";
            }

            return $lines;
        }

        if (preg_match('/\b(?:enter|fill|type|input|provide)\b/i', $step)) {
            $mentionsName = (bool) preg_match('/\bname\b/i', $step);
            $mentionsEmail = (bool) preg_match('/\bemail\b/i', $step);
            $mentionsPassword = (bool) preg_match('/\bpassword\b/i', $step);

            if ($mentionsName) {
                $lines[] = "const nameInput = page.locator('input[name*=\"name\" i], input[id*=\"name\" i], input[placeholder*=\"name\" i]').first();";
                $lines[] = 'await nameInput.waitFor({ state: \'visible\', timeout: 10000 });';
                $lines[] = "await nameInput.fill('Test User');";
            }

            if ($mentionsEmail) {
                $emailExpr = "process.env.E2E_TEST_USER_EMAIL || 'demo@example.com'";
                if (preg_match('/([a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,})/', $step, $m)) {
                    $emailExpr = $this->jsString($m[1]);
                } elseif (preg_match('/\b(?:unique|new)\s+email\b/i', $step)) {
                    $emailExpr = '`e2e-${Date.now()}@example.com`';
                } elseif (preg_match('/\b(?:invalid|malformed)\s+email\b/i', $step)) {
                    $emailExpr = "'invalid-email'";
                }

                $lines[] = "const emailInput = page.locator('input[type=\"email\"], input[name*=\"email\" i], input[id*=\"email\" i], input[placeholder*=\"email\" i]').first();";
                $lines[] = "await emailInput.waitFor({ state: 'visible', timeout: 10000 });";
                $lines[] = "await emailInput.fill({$emailExpr});";
            }

            if ($mentionsPassword) {
                $passwordExpr = "process.env.E2E_TEST_USER_PASSWORD || 'password'";
                if (preg_match('/\b(?:incorrect|invalid|wrong)\s+password\b/i', $step)) {
                    $passwordExpr = "'WrongPassword!123'";
                } elseif (preg_match('/(\d+)-character\s+password/i', $step, $m)) {
                    $len = max(1, min(64, (int) $m[1]));
                    $passwordExpr = $this->jsString(str_repeat('a', $len));
                }

                $lines[] = "const passwordInput = page.locator('input[type=\"password\"], input[name*=\"password\" i], input[id*=\"password\" i]').first();";
                $lines[] = "await passwordInput.waitFor({ state: 'visible', timeout: 10000 });";
                $lines[] = "await passwordInput.fill({$passwordExpr});";

                if (preg_match('/password\s+confirmation|confirm\s+password/i', $step)) {
                    $confirmExpr = preg_match('/different\s+values/i', $step) ? "'DifferentPassword!456'" : $passwordExpr;
                    $lines[] = "const confirmInput = page.locator('input[type=\"password\"]').nth(1);";
                    $lines[] = "if (await confirmInput.count()) { await confirmInput.fill({$confirmExpr}); }";
                }
            }

            if ($lines !== []) {
                return $lines;
            }
        }

        if (preg_match('/\b(?:click|press|tap|submit)\b/i', $step)) {
            $label = $this->extractClickableLabel($step);
            if ($label !== null) {
                $regex = $this->jsRegex($label);
                $lines[] = "const target = page.getByRole('button', { name: {$regex} }).or(page.getByRole('link', { name: {$regex} })).or(page.locator('button[type=\"submit\"], input[type=\"submit\"]')).first();";
            } else {
                $lines[] = "const target = page.locator('button[type=\"submit\"], input[type=\"submit\"]').first();";
            }

            $lines[] = "await target.waitFor({ state: 'visible', timeout: 10000 });";
            $lines[] = 'await target.click();';
            $lines[] = "await page.waitForLoadState('networkidle').catch(() => {});";
            $lines[] = 'await page.waitForTimeout(800);';

            return $lines;
        }

        if (preg_match('/\bwait\s+for\b/i', $step)) {
            $lines[] = "await page.waitForLoadState('networkidle').catch(() => {});";
            $lines[] = 'await page.waitForTimeout(500);';

            return $lines;
        }

        return [
            "await page.waitForLoadState('domcontentloaded');",
        ];
    }

    /**
     * @return array<int, string>
     */
    private function compileExpectedResult(string $expectedResult): array
    {
        $lines = [
            "await expect(page.locator('body')).toBeVisible();",
        ];

        if (preg_match('/(?:redirected|navigates?)\s+to\s+(\/[a-zA-Z0-9_\-\/]*)/i', $expectedResult, $m)) {
            $targetPath = rtrim($m[1], '.,;');
            if ($targetPath !== '') {
                $pathLiteral = $this->jsString($targetPath);
                $lines[] = "await page.waitForURL((url) => url.pathname.includes({$pathLiteral}), { timeout: 10000 });";
            }
        }

        if (preg_match('/remains?\s+on\s+(\/[a-zA-Z0-9_\-\/]*)/i', $expectedResult, $m)) {
            $stayPath = rtrim($m[1], '.,;');
            if ($stayPath !== '') {
                $regex = $this->jsRegex($stayPath);
                $lines[] = "await expect(page).toHaveURL({$regex});";
            }
        }

        if (preg_match('/\b(?:error|invalid|validation|required|taken|mismatch|rate-limit)\b/i', $expectedResult)) {
            $lines[] = "const hasNativeInvalid = (await page.locator('input:invalid').count()) > 0;";
            $lines[] = 'if (!hasNativeInvalid) {';
            $lines[] = "  const feedback = page.locator('[role=\"alert\"], [aria-invalid=\"true\"], .error, [class*=\"error\" i], [class*=\"destructive\" i], [class*=\"invalid\" i], [data-sonner-toast]').first();";
            $lines[] = '  await expect(feedback).toBeVisible({ timeout: 5000 });';
            $lines[] = '}';
        }

        return $lines;
    }

    private function isPreNavigationStep(string $step): bool
    {
        return (bool) preg_match('/clear.*(?:cookie|local\s*storage|session)|resize.*viewport/i', $step);
    }

    private function extractClickableLabel(string $step): ?string
    {
        if (preg_match('/"([^"]{2,40})"/', $step, $m)) {
            return trim($m[1]);
        }

        if (preg_match('/\bclick\s+(?:the\s+)?([A-Za-z0-9][A-Za-z0-9\s\/\-]{1,35}?)(?:\s+(?:button|link|icon|tab|item))?(?:[.,]|$)/i', $step, $m)) {
            $candidate = trim($m[1]);
            if ($candidate !== '' && ! preg_match('/^(?:submit|form|registration form|login form)$/i', $candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function jsString(string $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '""';
    }

    private function jsRegex(string $value): string
    {
        $escaped = preg_replace('/[.*+?^${}()|[\]\\/]/', '\\\\$0', $value) ?? $value;

        return "/{$escaped}/i";
    }
}
