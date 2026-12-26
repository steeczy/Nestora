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

    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'signature_secret_key' => env('MIDTRANS_SIGNATURE_SECRET_KEY'),
        'is_production' => env('MIDTRANS_IS_PRODUCTION', false),
    ],

    /*
    | Nomor kontak bisnis publik (bukan credential). Satu sumber untuk footer
    | dan WhatsApp: NESTORA_PENGELOLA_NO_HP. Kosongkan bila belum ada; semua
    | komponen kontak publik tidak dirender sampai nomor valid.
    */
    'kontak' => [
        'public_phone' => env('NESTORA_PENGELOLA_NO_HP'),
    ],

    'fonnte' => [
        'enabled' => (bool) env('FONNTE_ENABLED', false),
        'token' => env('FONNTE_TOKEN'),
        'base_url' => env('FONNTE_BASE_URL', 'https://api.fonnte.com'),
        'timeout' => (int) env('FONNTE_TIMEOUT', 10),
    ],

];
