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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'google_apps_script' => [
        'url' => env('GOOGLE_APPS_SCRIPT_URL'),
        'token' => env('GOOGLE_APPS_SCRIPT_TOKEN'),
        'timeout' => env('GOOGLE_APPS_SCRIPT_TIMEOUT', 15),
    ],

    'fne' => [
        'url' => env('FNE_API_URL'),
        'key' => env('FNE_API_KEY'),
        'timeout' => env('FNE_API_TIMEOUT', 15),
    ],

    'ocr' => [
        'space_api_key' => env('OCR_SPACE_API_KEY'),
        'space_url' => env('OCR_SPACE_URL', 'https://api.ocr.space/parse/image'),
        'timeout' => env('OCR_TIMEOUT', 25),
    ],

    'ai' => [
        'provider' => env('AI_PROVIDER'), // auto | gemini | groq | openai
        'gemini_key' => env('GEMINI_API_KEY'),
        'gemini_model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
        'groq_key' => env('GROQ_API_KEY'),
        'groq_model' => env('GROQ_MODEL', 'llama-3.3-70b-versatile'),
        'api_url' => env('AI_API_URL'),
        'api_key' => env('AI_API_KEY'),
        'model' => env('AI_MODEL', 'llama-3.3-70b-versatile'),
        'timeout' => env('AI_TIMEOUT', 25),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
