<?php

$localAppData = getenv('LOCALAPPDATA') ?: storage_path('app');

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

    'qr' => [
        'public_hostname_file' => env(
            'QR_PUBLIC_HOSTNAME_FILE',
            $localAppData.DIRECTORY_SEPARATOR.'UnitySacco'.DIRECTORY_SEPARATOR.'public-hostname.txt'
        ),
    ],

    'member_quality' => [
        'python' => env('MEMBER_QUALITY_PYTHON', PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3'),
    ],

];
