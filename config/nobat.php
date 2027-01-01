<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Booking settings
    |--------------------------------------------------------------------------
    |
    | lead_time_minutes: minimum notice required before a slot can be booked.
    | max_advance_days:  how far into the future customers may book.
    |
    */

    'booking' => [
        'lead_time_minutes' => 30,
        'max_advance_days' => 14,
    ],

    /*
    |--------------------------------------------------------------------------
    | SMS notifications
    |--------------------------------------------------------------------------
    |
    | Driver used to deliver SMS messages. The "log" driver writes messages
    | to the Laravel log which is handy for local development; replace it
    | with a real gateway (Kavenegar, FarazSMS, ...) by implementing
    | App\Services\Sms\Contracts\SmsDriver.
    |
    */

    'sms' => [
        'driver' => env('NOBAT_SMS_DRIVER', 'log'),
        'reminders' => (bool) env('NOBAT_SMS_REMINDERS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Online payments
    |--------------------------------------------------------------------------
    |
    | driver: resolves the gateway through App\Services\Payment\PaymentManager.
    |         "log" instantly succeeds without the network (local + tests);
    |         "zarinpal" talks to the ZarinPal v4 API (sandbox by default).
    | default_deadline_minutes: how long an unpaid booking holds its slot
    |         when the business does not override it.
    |
    */

    'payment' => [
        'driver' => env('NOBAT_PAYMENT_DRIVER', 'log'),
        'default_deadline_minutes' => (int) env('PAYMENT_HOLD_MINUTES', 15),
        'gateways' => [
            'zarinpal' => [
                'merchant_id' => env('ZARINPAL_MERCHANT_ID'),
                'sandbox' => (bool) env('ZARINPAL_SANDBOX', true),
                'timeout' => 10,
                'retries' => 2,
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Database backups
    |--------------------------------------------------------------------------
    |
    | keep:           the daily `nobat:backup` always prunes to the N newest
    |                 snapshots (--keep overrides for one-off runs).
    | disk:           a local backup dies with its disk, so every fresh
    |                 snapshot is also copied off the box when this names a
    |                 Filesystem disk ("s3" — AWS_* keys in .env). Null keeps
    |                 backups local-only: fine for development, never for a
    |                 real deployment.
    | remote_prefix:  directory the snapshots land in on the remote disk.
    |
    */

    'backup' => [
        'keep' => (int) env('NOBAT_BACKUP_KEEP', 14),
        'disk' => env('NOBAT_BACKUP_DISK'),
        'remote_prefix' => env('NOBAT_BACKUP_REMOTE_PREFIX', 'backups'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Trusted proxy headers
    |--------------------------------------------------------------------------
    |
    | trust_cf_ip: honour the CF-Connecting-IP header (collapsing
    | X-Forwarded-For onto it) ONLY when requests really arrive through
    | Cloudflare — the demo chain is Cloudflare → Render → artisan serve,
    | so the demo image enables it. Any other deployment must keep this
    | off: without Cloudflare in front, a client can set that header
    | itself and forge its address, which would defeat every per-IP
    | rate limit (bookings, OTP, guest cancel).
    |
    */

    'proxy' => [
        'trust_cf_ip' => (bool) env('NOBAT_TRUST_CF_IP', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate limits (requests per minute)
    |--------------------------------------------------------------------------
    |
    | Each entry is a named limiter (routes use `throttle:<name>`) with its
    | own counter, keyed by the signed-in user or else the client IP. Plain
    | `throttle:N,M` middleware shares ONE counter per visitor across every
    | throttled route, which let gallery images and calendar browsing use up
    | the booking allowance — never go back to it.
    |
    */

    'rate_limits' => [
        'media' => 120,
        'slots' => 60,
        'booking' => 10,
        'booking-show' => 30,
        'booking-ics' => 30,
        'guest-cancel' => 5,
        'reschedule' => 10,
        'review' => 10,
        'discount-check' => 20,
        'waitlist' => 10,
        'payment-callback' => 60,
        'payment-initiate' => 20,
        'invoice-pdf' => 30,
        'webhook-ping' => 6,
        'register' => 10,
        'login' => 5,
        'otp-request' => 10,
        'otp-verify' => 10,
        'password-email' => 5,
        'password-reset' => 10,
        'email-verify' => 6,
        'email-verification-notification' => 6,
        'api-token' => 10,
        'api' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Demo mode
    |--------------------------------------------------------------------------
    |
    | Throwaway demo deployments (the Render demo image sets NOBAT_DEMO)
    | show the ready-made demo accounts on the login page with one-click
    | sign-in. Keep this disabled for real installations.
    |
    */

    'demo' => env('NOBAT_DEMO', false),

    /*
    |--------------------------------------------------------------------------
    | Contact link
    |--------------------------------------------------------------------------
    |
    | Where a visitor who wants Nobat for their own business can reach the
    | operator: an https:// page, a mailto: address or a tel: number. When
    | set, the landing page shows a short "for business owners" section and
    | the footer's business sign-up link points there; anything else is
    | ignored (App\Support\ContactLink). Set it on the host, not in the
    | repository.
    |
    */

    'contact_url' => env('NOBAT_CONTACT_URL'),
    'contact_email' => env('NOBAT_CONTACT_EMAIL'),

];
