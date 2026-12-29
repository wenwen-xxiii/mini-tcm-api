<?php

return [

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'ai' => [
        'provider' => env('AI_PROVIDER', 'gemini'),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
    ],

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-sonnet-4-20250514'),
    ],

    'github' => [
        'token' => env('GITHUB_TOKEN'),
        'e2e_repo' => env('GITHUB_E2E_REPO', 'sc-frontend-e2e'),
        'base_branch' => env('GITHUB_BASE_BRANCH', 'main'),
    ],

    'jira' => [
        'base_url' => env('JIRA_BASE_URL'),
        'user_email' => env('JIRA_USER_EMAIL'),
        'api_token' => env('JIRA_API_TOKEN'),
        'project_key' => env('JIRA_PROJECT_KEY', 'QA'),
    ],

    'ci' => [
        'ingest_secret' => env('CI_INGEST_SECRET'),
        'staging_urls' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('SC_FRONTEND_STAGING_URLS', 'https://staging.sc-frontend.example.com'))
        ))),
    ],

    'playwright' => [
        'runner' => env('PLAYWRIGHT_RUNNER', 'local'),
        'e2e_dir' => env('PLAYWRIGHT_E2E_DIR', base_path('../sc-frontend-e2e')),
        'workflow_file' => env('PLAYWRIGHT_WORKFLOW_FILE', 'playwright.yml'),
        'test_user_email' => env('E2E_TEST_USER_EMAIL'),
        'test_user_password' => env('E2E_TEST_USER_PASSWORD'),
    ],

];
