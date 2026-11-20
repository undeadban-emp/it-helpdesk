<?php

namespace App\Contracts;

/**
 * Delivers a one-time sign-up code to a mobile number.
 *
 * Today the only driver is "preview" (the code is shown on screen as an alert).
 * To go live, add an SMS gateway class that implements this interface and bind it
 * in AppServiceProvider when config('helpdesk.otp.driver') is e.g. "sms".
 */
interface OtpSender
{
    public function send(string $phone, string $code, string $name): void;

    /** True when the code may be shown on screen (testing only; never for real SMS). */
    public function showsCodeOnScreen(): bool;
}
