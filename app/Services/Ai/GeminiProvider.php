<?php

namespace App\Services\Ai;

use App\Models\Component;
use App\Models\ComponentDoc;
use App\Services\SecretRedactor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiProvider implements AiProviderInterface
{
    public function providerName(): string
    {
        return 'gemini';
    }

    public function modelName(): string
    {
        return (string) config('services.gemini.model', 'gemini-3.8-flash');
    }

    public function generateProposals(Component $component, ComponentDoc $doc, Collection $affectedTestCases): array
    {
        $apiKey = (string) config('services.gemini.api_key', '');
        if ($apiKey === '') {
            return (new DeterministicFallbackGenerator)->generate($component, $doc, $affectedTestCases);
        }

        $model = $this->modelName();
        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        $prompt = AiPromptBuilder::build($component, $doc, $affectedTestCases);

        $response = Http::connectTimeout(15)
            ->timeout(120)
            ->acceptJson()
            ->post($endpoint, [
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => [['text' => $prompt]],
                    ],
                ],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'temperature' => 0.2,
                ],
            ]);

        if (! $response->successful()) {
            $message = SecretRedactor::redact($response->body()) ?: 'Gemini API request failed.';
            throw new RuntimeException("Gemini API error ({$response->status()}): {$message}");
        }

        $rawText = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');

        return AiResponseValidator::parseAndValidate($rawText, $affectedTestCases);
    }
}
