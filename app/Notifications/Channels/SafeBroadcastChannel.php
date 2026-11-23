<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Channels\BroadcastChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends a notification over the WebSocket (Laravel Reverb) for instant pop-ups with sound
 * on the website and the Android app. If Reverb is down, the failure is only logged: the
 * notification is still saved in the database (bell / Alerts) and the request carries on.
 */
class SafeBroadcastChannel extends BroadcastChannel
{
    public function send($notifiable, Notification $notification)
    {
        try {
            return parent::send($notifiable, $notification);
        } catch (Throwable $e) {
            Log::warning('Real-time alert not sent (is `php artisan reverb:start` running?): '.$e->getMessage());

            return null;
        }
    }
}
