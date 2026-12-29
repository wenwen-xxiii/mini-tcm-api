<?php

namespace App\Services\Ai;

use App\Models\TestCase;
use Illuminate\Support\Collection;
use RuntimeException;

class AiResponseValidator
{
    /**
     * @param  Collection<int, TestCase>  $affectedTestCases
     * @return array<int, array{
     *   target_test_case_id: int|null,
     *   title: string,
     *   steps: array<int, string>,
     *   expected_result: string,
     *   playwright_script: string
     * }>
     */
    public static function parseAndValidate(string $rawText, Collection $affectedTestCases): array
    {
        $cleaned = trim($rawText);
        if (preg_match('/```(?:json)?\s*(.*?)\s*```/s', $cleaned, $m)) {
            $cleaned = trim($m[1]);
        }

        $decoded = json_decode($cleaned, true);
        if (! is_array($decoded) || ! isset($decoded['proposals']) || ! is_array($decoded['proposals']) || count($decoded['proposals']) === 0) {
            throw new RuntimeException('AI provider returned malformed JSON or an empty proposals array.');
        }

        $allowedTargetIds = $affectedTestCases->pluck('id')->all();
        $validated = [];

        foreach ($decoded['proposals'] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $title = trim((string) ($item['title'] ?? ''));
            $steps = is_array($item['steps'] ?? null)
                ? array_values(array_filter(array_map('strval', $item['steps']), fn ($s) => trim($s) !== ''))
                : [];
            $expected = trim((string) ($item['expected_result'] ?? ''));
            $script = trim((string) ($item['playwright_script'] ?? ''));

            if ($title === '' || $steps === [] || $expected === '' || $script === '') {
                continue;
            }

            $targetId = isset($item['target_test_case_id']) && is_numeric($item['target_test_case_id'])
                ? (int) $item['target_test_case_id']
                : null;

            if ($targetId !== null && ! in_array($targetId, $allowedTargetIds, true)) {
                $targetId = null;
            }

            $validated[] = [
                'target_test_case_id' => $targetId,
                'title' => mb_substr($title, 0, 255),
                'steps' => $steps,
                'expected_result' => $expected,
                'playwright_script' => $script,
            ];
        }

        if ($validated === []) {
            throw new RuntimeException('AI provider returned no valid test case proposals.');
        }

        return $validated;
    }
}
