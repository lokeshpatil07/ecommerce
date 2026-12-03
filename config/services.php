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

    'shiprocket' => [
        'email' => env('SHIPROCKET_EMAIL'),
        'password' => env('SHIPROCKET_PASSWORD'),
        'base_url' => env('SHIPROCKET_BASE_URL', 'https://apiv2.shiprocket.in/v1/external'),
        'pickup_location' => env('SHIPROCKET_PICKUP_LOCATION', 'work'),
        'pickup_pincode' => env('SHIPROCKET_PICKUP_PINCODE', '411014'),
        'default_weight' => (float)env('SHIPROCKET_DEFAULT_WEIGHT', 0.2), // In kg (200g standard jewellery package)
        'default_dimensions' => [
            'length' => (float)env('SHIPROCKET_DEFAULT_LENGTH', 10), // cm
            'breadth' => (float)env('SHIPROCKET_DEFAULT_BREADTH', 10), // cm
            'height' => (float)env('SHIPROCKET_DEFAULT_HEIGHT', 5), // cm
        ],
        'auto_create_shipment' => env('SHIPROCKET_AUTO_CREATE_SHIPMENT', false),
        'webhook_token' => env('SHIPROCKET_WEBHOOK_TOKEN'),
    ],

    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID', env('RAZORPAY_KEY')),
        'key_secret' => env('RAZORPAY_KEY_SECRET', env('RAZORPAY_SECRET')),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
        'currency' => env('RAZORPAY_CURRENCY', 'INR'),
    ],

];
