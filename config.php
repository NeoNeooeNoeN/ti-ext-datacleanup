<?php

/*
 * DataCleanup configuration.
 *
 * Boolean settings must use real PHP true/false values.
 * Review every value before setting 'enabled' => true.
 * Run `php artisan datacleanup:run --dry-run` first.
 */
return [
    // Master switch for the scheduled runs. Manual runs with --force work regardless.
    'enabled' => false,

    // true = count and log only, never change data (also applies to scheduled runs).
    'dry_run' => true,

    // Daily run time (HH:MM) in the TastyIgniter 'timezone' setting (fallback: application timezone).
    // 00:00 = midnight after the order/reservation day, local time.
    'run_at' => '00:00',

    'orders' => [
        // 'delete' | 'anonymize' | 'off'
        'mode' => 'anonymize',

        // The order date (pickup/delivery day, orders.order_date) must be at least this many days
        // in the past. Minimum 1. With run_at 00:00 and 1: everything up to and including yesterday.
        'after_days' => 1,

        // true  = also orders that staff never moved to a final status, once their day is over.
        // false = only orders in completed_order_status or canceled_order_status; others are reported.
        'include_open' => false,

        // Abandoned checkouts (never paid / never placed, orders.processed empty) are deleted after
        // this many hours regardless of mode. 0 = never.
        'unfinished_after_hours' => 24,

        // Only when include_open = false: open orders older than this many days are reported.
        'report_open_after_days' => 7,

        // Only when mode = anonymize: hard-delete anonymized orders after this many days. 0 = never.
        // Example: 3653 = 10 years.
        'purge_anonymized_after_days' => 0,

        // Additional tables holding rows per order that must go when an order is deleted.
        // Format: table => order id column. Tables that do not exist are skipped.
        'related_tables' => [
            'printorders_jobs' => 'order_id',
        ],
    ],

    'reservations' => [
        // 'delete' | 'anonymize' | 'off'
        'mode' => 'anonymize',

        // Reservation date must be at least this many days in the past. Minimum 1.
        'after_days' => 1,

        // Only when mode = anonymize: hard-delete anonymized reservations after this many days. 0 = never.
        'purge_anonymized_after_days' => 0,
    ],

    // Stored carts of logged-in customers this many hours after their last change. 0 = never. Runs hourly.
    // Guest carts live in the PHP session; their lifetime is SESSION_LIFETIME in .env (minutes).
    'carts_after_hours' => 24,

    // Admin notifications (contain customer names) after this many days. 0 = never. Runs hourly.
    'notifications_after_days' => 30,

    // Expired reservation table holds after this many hours. 0 = never. Runs hourly.
    'table_holds_after_hours' => 24,
];
