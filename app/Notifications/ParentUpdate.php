<?php

namespace App\Notifications;

use App\Support\NotificationText;
use Illuminate\Notifications\Notification;

/** Something new for a parent: a bill, a payment received, or a teacher's comment / note. */
class ParentUpdate extends Notification
{
    public function __construct(public string $key, public array $params, public int $studentId)
    {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return NotificationText::make($this->key, $this->params, route('parent.home', ['child' => $this->studentId]));
    }
}
