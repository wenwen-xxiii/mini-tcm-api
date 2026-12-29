<?php

namespace App\Services\Ai;

use App\Models\Component;
use App\Models\ComponentDoc;
use App\Services\SecretRedactor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ClaudeProvider implements AiProviderInterface
{
    public function providerName(): string
    {
        return 'claude';
    }

    public function modelName(): string
    {
        return (string) config('services.anthropic.model', 'claude-sonnet-4-20250514');
    }

    public function generateProposals(Component $component, ComponentDoc $doc, Collection $affectedTestCases): array
    {
        $apiKey = (string) config('services.anthropic.api_key', '');
        if ($apiKey === '') {
            return (new DeterministicFallbackGenerator)->generate($component, $doc, $affectedTestCases);
        }

        $prompt = AiPromptBuilder::build($component, $doc, $affectedTestCases);

        $response = Http::timeout(60)
            ->acceptJson()
            ->withHeaders([
                'x-api-key' => $apiKey,
                'anthropic-version' => '2023-06-01',
            ])
            ->post('https://api.anthropic.com/v1/messages', [
                'model' => $this->modelName(),
                'max_tokens' => 4096,
                'temperature' => 0.2,
                'messages' => [
                    ['role' => 'user', 'content' => $prompt],
                ],
            ]);

        if (! $response->successful()) {
            $message = SecretRedactor::redact($response->body()) ?: 'Anthropic Claude API request failed.';
            throw new RuntimeException("Claude API error ({$response->status()}): {$message}");
        }

        $rawText = (string) data_get($response->json(), 'content.0.text', '');

        return AiResponseValidator::parseAndValidate($rawText, $affectedTestCases);
    }
}
