<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class FrontmatterParser
{
    public const REQUIRED_FRONTMATTER_KEYS = ['component', 'route', 'test_ids'];

    public const REQUIRED_SECTIONS = ['Inputs', 'Validations', 'States', 'Expected Behavior'];

    /**
     * Safely parse YAML frontmatter (key: value and simple lists — no object deserialization)
     * and validate required frontmatter fields and Markdown sections.
     *
     * @return array{frontmatter: array<string, mixed>, body: string}
     *
     * @throws ValidationException
     */
    public function parseAndValidate(string $markdown): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim($markdown));

        if (! preg_match('/\A---\n(.*?)\n---\n?(.*)\z/s', $normalized, $matches)) {
            throw ValidationException::withMessages([
                'markdown_content' => ['Component documentation must begin with valid YAML frontmatter delimited by "---".'],
            ]);
        }

        $rawFrontmatter = $matches[1];
        $body = trim($matches[2]);
        $frontmatter = $this->parseSimpleYaml($rawFrontmatter);

        $errors = [];

        if (empty($frontmatter['component']) || ! is_string($frontmatter['component'])) {
            $errors['markdown_content'][] = 'Frontmatter must include a non-empty "component" name.';
        }

        if (empty($frontmatter['route']) || ! is_string($frontmatter['route']) || ! str_starts_with($frontmatter['route'], '/')) {
            $errors['markdown_content'][] = 'Frontmatter must include a "route" starting with "/".';
        }

        if (empty($frontmatter['test_ids']) || ! is_array($frontmatter['test_ids'])) {
            $errors['markdown_content'][] = 'Frontmatter must include at least one "test_ids" entry.';
        }

        foreach (self::REQUIRED_SECTIONS as $section) {
            $pattern = '/^##\s+'.preg_quote($section, '/').'\b/im';
            if (! preg_match($pattern, $body)) {
                $errors['markdown_content'][] = "Documentation body must include a \"## {$section}\" section.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'frontmatter' => $frontmatter,
            'body' => $body,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function parseSimpleYaml(string $yaml): array
    {
        $result = [];
        $currentListKey = null;

        foreach (explode("\n", $yaml) as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            if (str_starts_with($trimmed, '- ') && $currentListKey !== null) {
                $value = trim(substr($trimmed, 2));
                $result[$currentListKey][] = $this->stripQuotes($value);

                continue;
            }

            if (preg_match('/^([a-zA-Z0-9_-]+)\s*:\s*(.*)$/', $trimmed, $m)) {
                $key = $m[1];
                $rawValue = trim($m[2]);

                if ($rawValue === '') {
                    $result[$key] = [];
                    $currentListKey = $key;
                } elseif (str_starts_with($rawValue, '[') && str_ends_with($rawValue, ']')) {
                    $inner = trim(substr($rawValue, 1, -1));
                    $items = $inner === '' ? [] : array_values(array_filter(
                        array_map(fn (string $v) => $this->stripQuotes(trim($v)), explode(',', $inner)),
                        fn (string $v) => $v !== ''
                    ));
                    $result[$key] = $items;
                    $currentListKey = null;
                } else {
                    $result[$key] = $this->stripQuotes($rawValue);
                    $currentListKey = null;
                }
            }
        }

        return $result;
    }

    private function stripQuotes(string $value): string
    {
        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            return substr($value, 1, -1);
        }

        return $value;
    }
}
