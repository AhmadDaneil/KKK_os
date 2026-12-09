<?php

return [

    'jakim_calendar' => [
        'url' => env('JAKIM_CALENDAR_URL', 'https://www.e-solat.gov.my/index.php'),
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

    'billplz' => [
        'enabled' => env('BILLPLZ_ENABLED', false),
        'secret_key' => env('BILLPLZ_SECRET_KEY'),
        'base_url' => env('BILLPLZ_BASE_URL', 'https://www.billplz-sandbox.com/api'),
        'x_signature_key' => env('BILLPLZ_X_SIGNATURE_KEY'),
        'collection_id' => env('BILLPLZ_COLLECTION_ID'),
        'duitnow_qr_enabled' => env('BILLPLZ_DUITNOW_QR_ENABLED', false),
    ],

    'wabot' => [
        'royalicious_booking' => [
            'payment_button_template' => env('WABOT_RYC_DEPOSIT_BUTTON_TEMPLATE', ''),
            'payment_button_url_prefix' => env('WABOT_RYC_DEPOSIT_BUTTON_URL_PREFIX', 'https://www.billplz-sandbox.com/'),
        ],
        'booking_confirmation' => [
            'public_url' => env('WABOT_BOOKING_CONFIRMATION_PUBLIC_URL', env('APP_URL')),
            'templates' => [
                'royalicious' => env('WABOT_BOOKING_CONFIRMATION_ROYALICIOUS_BUTTON_TEMPLATE', ''),
            ],
        ],
        'progress_notifications' => [
            'enabled' => env('WABOT_PROGRESS_NOTIFICATIONS_ENABLED', true),
            'public_url' => env('WABOT_PROGRESS_NOTIFICATIONS_PUBLIC_URL', env('APP_URL')),
            'templates' => [
                'royalicious' => env('WABOT_PROGRESS_NOTIFICATIONS_ROYALICIOUS_TEMPLATE', 'order_progress_update'),
                'kingkadkahwin' => env('WABOT_PROGRESS_NOTIFICATIONS_KINGKADKAHWIN_TEMPLATE', ''),
                'destinasi-raja-sehari' => env('WABOT_PROGRESS_NOTIFICATIONS_DRS_TEMPLATE', ''),
                'cetaking' => env('WABOT_PROGRESS_NOTIFICATIONS_CETAKING_TEMPLATE', ''),
            ],
            'button_templates' => [
                'royalicious' => env('WABOT_PROGRESS_NOTIFICATIONS_ROYALICIOUS_BUTTON_TEMPLATE', ''),
            ],
        ],
        'payment_reminders' => [
            'enabled' => env('WABOT_PAYMENT_REMINDERS_ENABLED', false),
            'test_mode' => env('WABOT_PAYMENT_REMINDERS_TEST_MODE', false),
            'channel' => env('WABOT_PAYMENT_REMINDERS_CHANNEL', 'kingkadkahwin'),
            'public_url' => env('WABOT_PAYMENT_REMINDERS_PUBLIC_URL', env('APP_URL')),
            'templates' => [
                'royalicious' => env('WABOT_PAYMENT_REMINDERS_ROYALICIOUS_TEMPLATE', ''),
                'kingkadkahwin' => env('WABOT_PAYMENT_REMINDERS_KINGKADKAHWIN_TEMPLATE', ''),
            ],
            'button_templates' => [
                'royalicious' => env('WABOT_PAYMENT_REMINDERS_ROYALICIOUS_BUTTON_TEMPLATE', ''),
            ],
        ],
        'token' => env('WABOT_API_TOKEN'),
        'inbound_api_key' => env('WABOT_INBOUND_API_KEY'),
        'royalicious_automation_probe_token' => env('WABOT_RYC_AUTOMATION_PROBE_TOKEN'),
        'royalicious_booking_webhook_token' => env('WABOT_RYC_BOOKING_WEBHOOK_TOKEN'),
        'royalicious_booking_test_phone' => env('WABOT_RYC_BOOKING_TEST_PHONE'),
        'royalicious_production_booking_webhook_token' => env('WABOT_RYC_PRODUCTION_BOOKING_WEBHOOK_TOKEN'),
        'cetaking_booking_webhook_token' => env('WABOT_CK_BOOKING_WEBHOOK_TOKEN'),
        'cetaking_booking_test_phone' => env('WABOT_CK_BOOKING_TEST_PHONE'),
        'cetaking_production_booking_webhook_token' => env('WABOT_CK_PRODUCTION_BOOKING_WEBHOOK_TOKEN'),
        'base_url' => env('WABOT_BASE_URL', 'https://app.wabot.my'),
        'channels' => [
            'kingkadkahwin' => ['instance_id' => env('WABOT_KKK_INSTANCE_ID'), 'access_token' => env('WABOT_KKK_ACCESS_TOKEN')],
            'destinasi-raja-sehari' => ['instance_id' => env('WABOT_DRS_INSTANCE_ID'), 'access_token' => env('WABOT_DRS_ACCESS_TOKEN')],
            'cetaking' => ['instance_id' => env('WABOT_CK_INSTANCE_ID'), 'access_token' => env('WABOT_CK_ACCESS_TOKEN')],
            'royalicious' => ['instance_id' => env('WABOT_RYC_INSTANCE_ID'), 'access_token' => env('WABOT_RYC_ACCESS_TOKEN')],
        ],
    ],

];
