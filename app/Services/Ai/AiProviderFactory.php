<?php

namespace App\Services\Ai;

class AiProviderFactory
{
    public static function make(?string $provider = null): AiProviderInterface
    {
        $selected = strtolower($provider ?? (string) config('services.ai.provider', 'gemini'));

        return match ($selected) {
            'claude', 'anthropic' => new ClaudeProvider,
            default => new GeminiProvider,
        };
    }
}
