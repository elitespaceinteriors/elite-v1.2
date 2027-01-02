<?php

return [

    'website_blog' => [
        'url' => env('WEBSITE_BLOG_API_URL', 'https://elitespaceinteriors.com/wp-json/esi/v1'),
    ],

    // Fixed here, not in the settings screen, so changing settings cannot send the keys to another server.
    'whatsapp' => [
        // A bare site address gets the endpoint path, because the service refuses a POST to its home page.
        'url' => preg_replace('#^(https://[^/]+)/?$#', '$1/api/create-message', env('WHATSAPP_API_URL') ?: 'https://api.webglit.com'),
    ],

    'microsoft' => [
        'client_id' => env('MICROSOFT_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CLIENT_SECRET'),
        'tenant_id' => env('MICROSOFT_TENANT_ID'),
        'tenant_ids' => array_filter(array_map('trim', explode(',', (string) env('MICROSOFT_TENANT_IDS', env('MICROSOFT_TENANT_ID', ''))))),
        'redirect' => env('MICROSOFT_REDIRECT_URI', env('APP_URL').'/auth/microsoft/callback'),
    ],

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
