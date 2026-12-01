<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Meta WhatsApp Cloud API Configuration (Platform-Managed)
    |--------------------------------------------------------------------------
    */

    'api_version' => env('WHATSAPP_API_VERSION', 'v22.0'),

    'verify_token' => env('WHATSAPP_VERIFY_TOKEN', ''),

    'app_secret' => env('WHATSAPP_APP_SECRET', ''),

    'base_url' => env('WHATSAPP_BASE_URL', 'https://graph.facebook.com'),

    'meta_app_id' => env('WHATSAPP_META_APP_ID', ''),

    'embedded_signup_config_id' => env('WHATSAPP_EMBEDDED_SIGNUP_CONFIG_ID', ''),

    'ca_bundle' => env('WHATSAPP_CA_BUNDLE', ''),

    /*
    |--------------------------------------------------------------------------
    | Developer / Sandbox Test Number (Used by CLI & Local Sandbox Mode)
    |--------------------------------------------------------------------------
    */

    'test_account' => [
        'waba_id' => env('WHATSAPP_TEST_WABA_ID', ''),
        'phone_number_id' => env('WHATSAPP_TEST_PHONE_NUMBER_ID', ''),
        'access_token' => env('WHATSAPP_TEST_ACCESS_TOKEN', ''),
    ],

    'allow_local_test_reassign' => (bool) env('WHATSAPP_LOCAL_REASSIGN', true),

    /*
    |--------------------------------------------------------------------------
    | Data Retention (days)
    |--------------------------------------------------------------------------
    | Raw webhook payloads are deleted daily once older than this limit.
    | Team Inbox conversations are not affected.
    */

    'webhook_retention_days' => (int) env('WHATSAPP_WEBHOOK_RETENTION_DAYS', 30),
];
