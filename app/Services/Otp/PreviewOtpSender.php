<?php

namespace App\Services\Otp;

use App\Contracts\OtpSender;
use Illuminate\Support\Facades\Log;

/**
 * Temporary OTP "delivery": nothing is sent. The sign-up page shows the code
 * in an alert instead, so the flow can be tested before an SMS gateway exists.
 */
class PreviewOtpSender implements OtpSender
{
    public function send(string $phone, string $code, string $name): void
    {
        Log::info('Sign-up OTP (preview mode, not sent by SMS)', [
            'phone' => substr($phone, 0, 4).'*****'.substr($phone, -2),
        ]);
    }

    public function showsCodeOnScreen(): bool
    {
        return true;
    }
}
