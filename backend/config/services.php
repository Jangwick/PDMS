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
