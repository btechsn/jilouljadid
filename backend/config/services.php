<?php

return [
    'orange_sms' => [
        'client_id' => env('ORANGE_SMS_CLIENT_ID'),
        'client_secret' => env('ORANGE_SMS_CLIENT_SECRET'),
        'sender_name' => env('ORANGE_SMS_SENDER_NAME', 'JiloulJadid'),
        'sender_address' => env('ORANGE_SMS_SENDER_ADDRESS'),
    ],

    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v21.0'),
        'invite_template' => env('WHATSAPP_INVITE_TEMPLATE'),
        'template_language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'fr'),
    ],

    'wave' => [
        'key' => env('WAVE_API_KEY'),
        'secret' => env('WAVE_API_SECRET'),
        'webhook_secret' => env('WAVE_WEBHOOK_SECRET'),
        'base_url' => env('WAVE_BASE_URL', 'https://api.wave.com'),
        'success_url' => env('WAVE_SUCCESS_URL', env('FRONTEND_URL', 'https://jilouljadid.com') . '/dons/succes'),
        'error_url' => env('WAVE_ERROR_URL', env('FRONTEND_URL', 'https://jilouljadid.com') . '/dons/echec'),
    ],

    'orange_money' => [
        'merchant_key' => env('ORANGE_MONEY_MERCHANT_KEY'),
        'client_id' => env('ORANGE_MONEY_CLIENT_ID'),
        'client_secret' => env('ORANGE_MONEY_CLIENT_SECRET'),
        'base_url' => env('ORANGE_MONEY_BASE_URL', 'https://api.orange.com/orange-money-webpay/dev/v1'),
        'return_url' => env('ORANGE_MONEY_RETURN_URL', env('FRONTEND_URL', 'https://jilouljadid.com') . '/dons/succes'),
        'cancel_url' => env('ORANGE_MONEY_CANCEL_URL', env('FRONTEND_URL', 'https://jilouljadid.com') . '/dons/echec'),
        'notif_url' => env('ORANGE_MONEY_NOTIF_URL', env('APP_URL', 'https://jilouljadid.com') . '/api/v1/payments/orange-money/webhook'),
    ],

    'paytech' => [
        'api_key' => env('PAYTECH_API_KEY'),
        'api_secret' => env('PAYTECH_API_SECRET'),
        'env' => env('PAYTECH_ENV', 'prod'),
        'base_url' => env('PAYTECH_BASE_URL', 'https://paytech.sn/api'),
        'ipn_url' => env('PAYTECH_IPN_URL', env('APP_URL', 'https://jilouljadid.com') . '/api/v1/payments/paytech/webhook'),
        'success_url' => env('PAYTECH_SUCCESS_URL', env('FRONTEND_URL', 'https://jilouljadid.com') . '/fr/soutien?status=success'),
        'cancel_url' => env('PAYTECH_CANCEL_URL', env('FRONTEND_URL', 'https://jilouljadid.com') . '/fr/soutien?status=cancel'),
    ],

    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'payment_link' => env('STRIPE_PAYMENT_LINK', env('NEXT_PUBLIC_STRIPE_DONATION_URL')),
        'success_url' => env('STRIPE_SUCCESS_URL', env('FRONTEND_URL', 'https://jilouljadid.com') . '/fr/soutien?status=success'),
        'cancel_url' => env('STRIPE_CANCEL_URL', env('FRONTEND_URL', 'https://jilouljadid.com') . '/fr/soutien?status=cancel'),
    ],

    'paypal' => [
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'client_secret' => env('PAYPAL_CLIENT_SECRET'),
        'mode' => env('PAYPAL_MODE', 'sandbox'),
        'webhook_id' => env('PAYPAL_WEBHOOK_ID'),
        // PayPal n’accepte pas le XOF : conversion à parité fixe vers l’euro.
        'currency' => 'EUR',
        'xof_per_unit' => 655.957,
    ],

    'webpush' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', 'mailto:Jilouljadid1@gmail.com'),
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
    ],
];
