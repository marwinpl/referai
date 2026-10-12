<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL'),
        'daily_cap' => env('GEMINI_DAILY_CAP', 100),
        'hourly_cap_per_user' => env('GEMINI_HOURLY_CAP_PER_USER', 10),
        'base_url' => env('GEMINI_BASE_URL'),
        'fake_endpoint' => env('GEMINI_FAKE_ENDPOINT', false),
        // USD per 1M tokens for the configured model/tier. Left at 0 (no
        // cost shown) until set — there's no single correct default across
        // Gemini models and pricing tiers, so a wrong guess here would be
        // worse than an honest $0.00 on the dashboard.
        'price_per_million_input_tokens' => (float) env('GEMINI_PRICE_PER_MILLION_INPUT_TOKENS', 0),
        'price_per_million_output_tokens' => (float) env('GEMINI_PRICE_PER_MILLION_OUTPUT_TOKENS', 0),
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

];
