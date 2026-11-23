<?php

return [

    /*
     * Backjob: the office can request a re-repair within this many days after a
     * ticket is resolved (like a service warranty). After that they file a new ticket.
     */
    'backjob_days' => (int) env('HELPDESK_BACKJOB_DAYS', 7),

    /*
     * Sign-up with Employee ID (DTRPayroll.dbo.Employees) + one-time code to the phone on file.
     * driver "preview" shows the code on screen (no SMS yet). Add an SMS driver later.
     */
    /*
     * Resolved tickets are recorded in the Accomplishment database (ITU-SERVER,
     * dbo.accomplishments) for the technician's linked Accomplishment account.
     * Only tickets resolved on/after `since` (go-live date) are sent: no backfill.
     */
    'accomplishment' => [
        'enabled' => (bool) env('HELPDESK_ACCOMPLISHMENT_ENABLED', true),
        'since' => env('HELPDESK_ACCOMPLISHMENT_SINCE', '2026-11-23'),
        'fallback_category' => (int) env('HELPDESK_ACCOMPLISHMENT_FALLBACK_CATEGORY', 16), // "Others"
    ],

    'otp' => [
        'driver' => env('HELPDESK_OTP_DRIVER', 'preview'),
        'length' => 6,
        'ttl_minutes' => 5,
        'max_attempts' => 5,      // wrong codes before a new one must be requested
        'resend_seconds' => 60,   // wait before "Resend code"
        'max_sends_per_hour' => 5,
        'verified_minutes' => 15, // time to finish creating the account after verifying
    ],

    'tracking' => [
        // GPS tracking was removed. Old trip ping history is deleted after this many days (Data Privacy Act).
        'keep_pings_days' => 30,
    ],
];
