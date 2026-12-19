<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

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

    // ── NRS e-Invoicing ─────────────────────────────────────────────────────
    'firs' => [
        'base_url' => env('FIRS_BASE_URL', 'https://sandbox.einvoice.firs.gov.ng'),
        // Per-company environment (Settings -> NRS). Production has no default:
        // set FIRS_PRODUCTION_URL once NRS gives you the live address.
        'sandbox_url'    => env('FIRS_SANDBOX_URL', 'https://sandbox.einvoice.firs.gov.ng'),
        'production_url' => env('FIRS_PRODUCTION_URL'),
        'timeout'  => env('FIRS_TIMEOUT', 30),
        'retries'  => env('FIRS_RETRIES', 2),
    ],

];
