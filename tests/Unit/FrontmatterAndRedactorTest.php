<?php

namespace Tests\Unit;

use App\Services\FrontmatterParser;
use App\Services\SecretRedactor;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FrontmatterAndRedactorTest extends TestCase
{
    public function test_frontmatter_parser_accepts_valid_template(): void
    {
        $markdown = <<<'MD'
---
component: LoginForm
route: /login
test_ids:
  - login-email
  - login-password
  - login-submit
---

## Inputs
- Email and password fields

## Validations
- Email must be valid

## States
- Idle, submitting, error

## Expected Behavior
- Redirects to dashboard on valid credentials
MD;

        $parsed = (new FrontmatterParser)->parseAndValidate($markdown);

        $this->assertSame('LoginForm', $parsed['frontmatter']['component']);
        $this->assertSame('/login', $parsed['frontmatter']['route']);
        $this->assertSame(['login-email', 'login-password', 'login-submit'], $parsed['frontmatter']['test_ids']);
    }

    public function test_frontmatter_parser_rejects_missing_required_keys_and_sections(): void
    {
        $this->expectException(ValidationException::class);

        (new FrontmatterParser)->parseAndValidate('# Just a heading without frontmatter');
    }

    public function test_secret_redactor_masks_tokens_and_keys(): void
    {
        $raw = 'Authorization: Bearer secretToken1234567890 key=AIzaSyDummyKey12345678901234567890';
        $redacted = SecretRedactor::redact($raw);

        $this->assertStringNotContainsString('secretToken1234567890', (string) $redacted);
        $this->assertStringNotContainsString('AIzaSyDummyKey12345678901234567890', (string) $redacted);
        $this->assertStringContainsString('[REDACTED]', (string) $redacted);
    }
}
