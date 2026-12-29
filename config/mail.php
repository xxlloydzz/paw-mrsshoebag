<?php

return [

    /*
    | Default Mailer
    |
    | Opsi ini mengatur layanan pengiriman email (mailer) default yang digunakan untuk mengirim
    | semua pesan email, kecuali jika layanan lain ditentukan secara eksplisit saat pesan dikirim.
    | Layanan pengiriman email tambahan dapat dikonfigurasi di dalam array "mailers".
    | Contoh untuk setiap jenis layanan pengiriman email telah disediakan.
    */

    'default' => env('MAIL_MAILER', 'log'),

    /*
    | Mailer Configurations
    |
    | Di sini Anda dapat mengonfigurasi semua layanan pengiriman email (mailer) yang digunakan oleh aplikasi Anda, beserta
    | pengaturan masing-masing. Beberapa contoh telah disiapkan untuk
    | Anda, dan Anda bebas menambahkan konfigurasi sendiri sesuai kebutuhan aplikasi Anda.
    |
    | Laravel mendukung berbagai driver "transport" email yang dapat digunakan
    | untuk mengirimkan surel. Anda dapat menentukan driver mana yang akan digunakan
    | untuk layanan pengiriman email Anda di bawah ini. Anda juga dapat menambahkan layanan pengiriman email lainnya jika
    | diperlukan.
    |
    | Yang didukung: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |                "postmark", "resend", "log", "array",
    |                "failover", "roundrobin"
    */

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
            'retry_after' => 60,
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    /*
    | Global "From" Address
    |
    | Anda mungkin menginginkan agar semua surel yang dikirim oleh aplikasi Anda berasal dari
    | alamat yang sama. Di sini, Anda dapat menentukan nama dan alamat yang
    | digunakan secara global untuk semua surel yang dikirim oleh aplikasi Anda.
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel')),
    ],

];
