<?php

namespace App\Services\Ai;

use App\Models\Component;
use App\Models\ComponentDoc;
use App\Models\TestCase;
use Illuminate\Support\Collection;

interface AiProviderInterface
{
    public function providerName(): string;

    public function modelName(): string;

    /**
     * Generate or update structured test case proposals and Playwright scripts from a component doc.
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
    public function generateProposals(Component $component, ComponentDoc $doc, Collection $affectedTestCases): array;
}
