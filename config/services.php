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
    // Badge „Systemzeit“: Abgleich mit dem Date-Header eines Servers im Netz
    'clock_check' => [
        'enabled' => env('CLOCK_CHECK_ENABLED', true),
    ],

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
         * HTTPS). Fällt auf die Self-Order-Basis-URL bzw. APP_URL
         * zurück, auch wenn die Variable leer in der .env steht.
         */
        'webhook_base_url' => env('SUMUP_WEBHOOK_BASE_URL') ?: env('SELF_ORDER_BASE_URL') ?: env('APP_URL'),

        /*
         * Tap to Pay: OAuth-App, über die das SumUp-Konto einmal
         * verbunden wird. Die App bekommt nur kurzlebige Tokens.
         * Redirect-URL bei SumUp: {webhook_base_url}/sumup/oauth/callback
         */
        'oauth_client_id' => env('SUMUP_OAUTH_CLIENT_ID'),
        'oauth_client_secret' => env('SUMUP_OAUTH_CLIENT_SECRET'),
        'oauth_scopes' => env('SUMUP_OAUTH_SCOPES', 'payments transactions.history user.profile_readonly'),
        'oauth_redirect_uri' => env('SUMUP_OAUTH_REDIRECT_URI') ?: null,
    ],

];
