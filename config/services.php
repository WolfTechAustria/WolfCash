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

    /*
     * SumUp: Kartenzahlung am Solo-Terminal (Cloud API) und
     * Online-Zahlung der Self-Order (Hosted Checkout).
     */
    'sumup' => [
        'base_url' => env('SUMUP_BASE_URL', 'https://api.sumup.com'),

        // Secret API Key (sup_sk_…), SumUp Dashboard > Entwickler
        'api_key' => env('SUMUP_API_KEY'),

        // Händlercode, z. B. MC12AB34
        'merchant_code' => env('SUMUP_MERCHANT_CODE'),

        // Affiliate Key der App, von der Cloud API verlangt
        'affiliate_app_id' => env('SUMUP_AFFILIATE_APP_ID'),
        'affiliate_key' => env('SUMUP_AFFILIATE_KEY'),

        /*
         * Öffentliche HTTPS-Adresse für Webhooks (SumUp verlangt
         * HTTPS). Fällt auf die Self-Order-Basis-URL zurück.
         */
        'webhook_base_url' => env('SUMUP_WEBHOOK_BASE_URL', env('SELF_ORDER_BASE_URL', env('APP_URL'))),
    ],

];
