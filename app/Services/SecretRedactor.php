<?php

namespace App\Services;

class SecretRedactor
{
    /**
     * Redact secrets, tokens, and authorization headers from strings before logging or persisting.
     */
    public static function redact(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        $patterns = [
            '/(Bearer\s+)[A-Za-z0-9\-._~+\/]+=*/i' => '$1[REDACTED]',
            '/(Basic\s+)[A-Za-z0-9+\/=]+/i' => '$1[REDACTED]',
            '/(x-api-key["\']?\s*[:=]\s*["\']?)[^"\'\s,}]+/i' => '$1[REDACTED]',
            '/(api[_-]?key["\']?\s*[:=]\s*["\']?)[^"\'\s,&}]+/i' => '$1[REDACTED]',
            '/(key=)[^&\s"\']+/i' => '$1[REDACTED]',
            '/(ghp_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,}|sk-ant-[A-Za-z0-9\-_]{20,}|AIza[A-Za-z0-9\-_]{20,})/' => '[REDACTED_SECRET]',
        ];

        $sanitized = $text;
        foreach ($patterns as $pattern => $replacement) {
            $sanitized = (string) preg_replace($pattern, $replacement, $sanitized);
        }

        // Also redact any exact configured secret values if present
        $configuredSecrets = array_filter([
            config('services.gemini.api_key'),
            config('services.anthropic.api_key'),
            config('services.github.token'),
            config('services.jira.api_token'),
            config('services.ci.ingest_secret'),
        ], fn ($value) => is_string($value) && strlen($value) >= 8);

        foreach ($configuredSecrets as $secret) {
            $sanitized = str_replace($secret, '[REDACTED]', $sanitized);
        }

        return mb_substr($sanitized, 0, 2000);
    }
}
