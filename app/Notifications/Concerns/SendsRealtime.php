<?php

namespace App\Notifications\Concerns;

use App\Notifications\Channels\SafeBroadcastChannel;
use Illuminate\Notifications\Messages\BroadcastMessage;

/**
 * Adds the real-time channel to a notification: database (bell) + mail (if email) + WebSocket.
 * The WebSocket message carries the same data as the bell row plus its id, and is sent right
 * away (no queue worker needed). Listen on the private channel App.Models.User.{id}.
 */
trait SendsRealtime
{
    public function via(object $notifiable): array
    {
        return [...(empty($notifiable->email) ? ['database'] : ['database', 'mail']), SafeBroadcastChannel::class];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return (new BroadcastMessage(['id' => $this->id, ...$this->toArray($notifiable)]))->onConnection('sync');
    }
}
