<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

class WorkflowNotification extends Notification
{
    /** @param array<string, mixed> $payload */
    public function __construct(public array $payload) {}

    public function via(User $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(User $notifiable): array
    {
        return $this->payload;
    }
}
