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

    'xero' => [
        'client_id' => env('XERO_CLIENT_ID'),
        'client_secret' => env('XERO_CLIENT_SECRET'),
        'redirect_uri' => env('XERO_REDIRECT_URI'),
        'legacy_token_encryption_key' => env('XERO_TOKEN_ENCRYPTION_KEY'),
    ],

    'docusign' => [
        'client_id' => env('DOCUSIGN_CLIENT_ID'),
        'client_secret' => env('DOCUSIGN_CLIENT_SECRET'),
        'environment' => env('DOCUSIGN_ENVIRONMENT', 'demo'),
        'redirect_uri' => env('DOCUSIGN_REDIRECT_URI'),
    ],
    'motorcheck' => [
        'base_url' => env('MOTORCHECK_BASE_URL', 'https://api.motorcheck.ie'),
        'timeout' => (int) env('MOTORCHECK_TIMEOUT', 15),
    ],

    'browser_push' => [
        'public_key' => env('WEB_PUSH_PUBLIC_KEY'),
        'private_key' => env('WEB_PUSH_PRIVATE_KEY'),
        'subject' => env('WEB_PUSH_SUBJECT') ?: env('APP_URL'),
    ],

    'lead_email_ingest' => [
        'secret' => env('LEAD_EMAIL_INGEST_SECRET'),
    ],

];
