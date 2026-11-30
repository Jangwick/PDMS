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

    // PDMS_ prefix so a machine-wide GEMINI_API_KEY cannot override the one in .env.
    'gemini' => [
        'key' => env('PDMS_GEMINI_API_KEY'),
        // Flash Lite on purpose: on Google's free tier it allows 500 requests a day and 15 a minute,
        // where the larger Flash models allow 20 a day. The notes are short summaries of supplied facts,
        // which it handles well and several times faster.
        'model' => env('PDMS_GEMINI_MODEL', 'gemini-3.1-flash-lite'),
    ],

    // The cluster's central gateway (HRMS, WFM, Payroll). PDMS signs in with its own
    // service account; the token is fetched and renewed by GatewayClient.
    'gateway' => [
        'url' => rtrim(env('PDMS_GATEWAY_URL', 'https://api.archonnellincorporated.com/api/v1'), '/'),
        'email' => env('PDMS_GATEWAY_EMAIL'),
        'password' => env('PDMS_GATEWAY_PASSWORD'),
        // Vercel Cron sends this as a Bearer token on the nightly sync call.
        'cron_secret' => env('CRON_SECRET'),
        // Seconds a sync may start new rows; it then stops cleanly and the next sync continues.
        'time_budget' => (int) env('PDMS_GATEWAY_TIME_BUDGET', 240),
    ],

    // YouTube Data API v3: finds a real embeddable video per generated lesson.
    'youtube' => [
        'key' => env('PDMS_YOUTUBE_API_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
