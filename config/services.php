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

    /*
    | Consulta de DNI (RENIEC) y RUC (SUNAT). Compatible con apis.net.pe y decolecta.
    | Sin token se usa el servicio público v1 (gratuito, con límite de uso).
    */
    'document_lookup' => [
        'url' => env('DOCUMENT_LOOKUP_URL', 'https://api.apis.net.pe/v2'),
        'public_url' => env('DOCUMENT_LOOKUP_PUBLIC_URL', 'https://api.apis.net.pe/v1'),
        'token' => env('DOCUMENT_LOOKUP_TOKEN'),
    ],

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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
