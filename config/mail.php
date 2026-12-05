<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('MAIL_MAILER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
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
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url(env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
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
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@arshwearfragrance.test'),
        'name' => env('MAIL_FROM_NAME', 'ARSH Wear & Fragrance'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Storefront Mail Branding
    |--------------------------------------------------------------------------
    |
    | Values used inside the transactional email templates so the shop keeps a
    | consistent look without duplicating strings in every Mailable.
    |
    | The name is deliberately *not* derived from APP_NAME any more: APP_NAME is
    | infrastructure level and can still carry a leftover value from an older
    | deployment, which then leaked an old brand into the mail header, the mail
    | footer and the sender name customers see in their inbox.
    |
    */

    'branding' => [
        'name' => env('MAIL_BRAND_NAME', 'ARSH Wear & Fragrance'),
        'support_email' => env('MAIL_SUPPORT_EMAIL', env('MAIL_FROM_ADDRESS', 'arshwareandfragrance@gmail.com')),
        'support_phone' => env('MAIL_SUPPORT_PHONE', '+92 3419591195'),
        'frontend_url' => env('FRONTEND_URL', 'http://localhost:9000'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Deliverability
    |--------------------------------------------------------------------------
    |
    | A From header that looks hand written ("ARSH Wear & Fragrance
    | <hello@…>") reads better than a bare address, and the local part is
    | routinely scored: `no-reply@` tells a filter the mail is bulk, so the shop
    | sends from `hello@` and takes replies on `support@`.
    |
    | The reply address itself lives in config/shop/brand.php: this file must
    | not declare a `reply_to` key, because Laravel treats that as a mailer-wide
    | global and then every message carries the header twice.
    |
    */

];
