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

    'resend' => [
        'key' => env('RESEND_KEY'),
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
    // Hanya dipakai untuk membaca status transaksi (Status API) dari backoffice.
    // Samakan dengan nilai di .env webstore.
    // Gateway WhatsApp (sama dengan webstore): pengingat order terlambat ke admin cabang
    'whatsapp' => [
        'api_url' => env('WA_API_URL'),
        'api_key' => env('WA_API_KEY'),
        // Dipakai bila cabang belum punya nomor notifikasi sendiri
        'admin_fallback' => env('WA_ADMIN_FALLBACK'),
    ],

    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
    ],
    'webstore' => [
        'asset_url' => env('WEBSTORE_ASSET_URL'),
    ],

];
