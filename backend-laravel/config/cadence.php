<?php

return [

    // All amounts are whole tomans. All times are stored in UTC.
    'display_timezone' => env('DISPLAY_TIMEZONE', 'Asia/Tehran'),

    'booking' => [
        // Minutes before the start when each reminder is sent, by SMS pattern.
        'reminders' => ['session.reminder.24h' => 1440, 'session.reminder.1h' => 60, 'session.reminder.10m' => 10],
        // A student who cancels this early gets everything back, later the late percentage.
        'free_cancel_hours' => 24,
        'late_refund_percent' => 50,
        // The classroom opens this many minutes before the start.
        'join_early_minutes' => 10,
    ],

    'payment' => [
        'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET', ''),
        'webhook_tolerance_seconds' => 300,
        'min_topup' => 50_000,
        'max_topup' => 100_000_000,
        'zarinpal' => [
            'base_url' => env('ZARINPAL_BASE_URL', 'https://payment.zarinpal.com'),
            'merchant_id' => env('ZARINPAL_MERCHANT_ID', ''),
        ],
    ],

    'bbb' => [
        // The classroom node, for example https://live.example.com/bigbluebutton
        'base_url' => env('BBB_BASE_URL', ''),
        'secret' => env('BBB_SECRET', ''),
        'timeout_seconds' => 8,
    ],

    'sms' => [
        // "log" writes to the log file; "kavenegar" sends real messages.
        'driver' => env('SMS_DRIVER', 'log'),
        'kavenegar_key' => env('KAVENEGAR_API_KEY', ''),
        // Our template name => the pattern name approved in the SMS panel.
        'patterns' => [
            'booking.confirmed' => env('SMS_PATTERN_CONFIRMED', 'cl-confirmed'),
            'booking.cancelled' => env('SMS_PATTERN_CANCELLED', 'cl-cancelled'),
            'session.reminder.24h' => env('SMS_PATTERN_24H', 'cl-reminder-24h'),
            'session.reminder.1h' => env('SMS_PATTERN_1H', 'cl-reminder-1h'),
            'session.reminder.10m' => env('SMS_PATTERN_10M', 'cl-reminder-10m'),
            'recording.ready' => env('SMS_PATTERN_RECORDING', 'cl-recording'),
        ],
        'backoff_seconds' => [30, 120, 600, 1800],
    ],

    'media' => [
        'disk' => env('MEDIA_DISK', 'local'),
        'max_bytes' => 2 * 1024 * 1024 * 1024,
        'chunk_bytes' => 5 * 1024 * 1024,
        'link_minutes' => 5,
        // Extension => MIME types the file's own bytes may have.
        'allowed' => [
            'pdf' => ['application/pdf'],
            'mp4' => ['video/mp4'],
            'mp3' => ['audio/mpeg'],
            'png' => ['image/png'],
            'jpg' => ['image/jpeg'],
            'zip' => ['application/zip'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        ],
        // Refused anywhere in the name, so "shell.php.pdf" does not get through.
        'blocked' => ['php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8', 'cgi', 'pl', 'py', 'sh', 'exe', 'bat', 'cmd', 'js', 'html', 'htm', 'svg', 'htaccess', 'asp', 'aspx', 'jsp'],
    ],

    'assistant' => [
        // Any chat-completions compatible endpoint. Empty = the built-in, rule-based adapter.
        'endpoint' => env('AI_ENDPOINT', ''),
        'key' => env('AI_API_KEY', ''),
        'model' => env('AI_MODEL', ''),
        'timeout_seconds' => 20,
    ],

    // Password of the seeded sample users; a random one is printed when empty.
    'demo_password' => env('DEMO_PASSWORD'),
];
