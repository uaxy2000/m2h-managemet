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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'meta' => [
        'app_id'       => env('META_APP_ID'),
        'app_secret'   => env('META_APP_SECRET'),
        'verify_token' => env('META_VERIFY_TOKEN'),
    ],

    'meta_ads' => [
        'access_token' => env('META_ADS_ACCESS_TOKEN'),
        'account_id'   => env('META_ADS_ACCOUNT_ID', 'act_744258568450122'),
        'app_id'       => env('META_ADS_APP_ID', '1250516030492703'),
    ],

    'backup' => [
        'key'    => env('BACKUP_AWS_KEY'),
        'secret' => env('BACKUP_AWS_SECRET'),
        'region' => env('BACKUP_AWS_REGION', 'eu-west-1'),
        'bucket' => env('BACKUP_AWS_BUCKET', 'zrr01'),
        'prefix' => env('BACKUP_AWS_PREFIX', 'm2h-backups'),
        'token'  => env('BACKUP_TOKEN'),
    ],

    'google' => [
        'client_id'     => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect'      => env('GOOGLE_REDIRECT_URI'),
    ],

    // IMIN B2B bot (n8n chat) — source of consultants' free times for the SP meeting card.
    // cron_token guards /api/sp-availability-sync (called by an external cron, e.g. cron-job.org).
    // ca_bundle is only for local machines whose antivirus re-signs HTTPS; leave it empty on the server.
    'imin_bot' => [
        'url'         => env('IMIN_BOT_URL'),
        'user'        => env('IMIN_BOT_USER'),
        'password'    => env('IMIN_BOT_PASSWORD'),
        'instance_id' => env('IMIN_BOT_INSTANCE_ID'),
        'cron_token'  => env('SP_CRON_TOKEN'),
        'ca_bundle'   => env('IMIN_BOT_CA_BUNDLE'),
    ],

    'whatsapp' => [
        'phone_number_id'      => env('WHATSAPP_PHONE_NUMBER_ID'),
        'business_account_id'  => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
        'template_waba_id'     => env('WHATSAPP_TEMPLATE_WABA_ID', env('WHATSAPP_BUSINESS_ACCOUNT_ID')),
        'token'                => env('WHATSAPP_TOKEN'),
        'verify_token'         => env('WHATSAPP_VERIFY_TOKEN'),
    ],

];
