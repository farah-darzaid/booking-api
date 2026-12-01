<?php

return [
    // Granularity of the start times offered to customers (minutes).
    'slot_step_minutes' => (int) env('BOOKING_SLOT_STEP', 15),

    // A slot must start at least this many minutes from now.
    'min_notice_minutes' => (int) env('BOOKING_MIN_NOTICE', 60),

    // How far ahead customers can book (days).
    'max_advance_days' => (int) env('BOOKING_MAX_ADVANCE_DAYS', 60),

    // Owner account created by the seeder (development only).
    'admin_email' => env('ADMIN_EMAIL', 'owner@example.com'),
    'admin_password' => env('ADMIN_PASSWORD', 'password'),
];
