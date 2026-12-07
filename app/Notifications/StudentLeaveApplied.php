<?php

namespace App\Notifications;

use App\Models\StudentLeave;
use App\Support\NotificationText;
use Illuminate\Notifications\Notification;

/** Sent to the student's 1-to-1 teachers and the branch admins when a parent applies leave for a child. */
class StudentLeaveApplied extends Notification
{
    public function __construct(public StudentLeave $leave, public string $url)
    {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return NotificationText::make(':student is on leave: :dates (:reason)', [
            'student' => $this->leave->student->name,
            'dates' => $this->leave->dateRange(),
            'reason' => $this->leave->reason,
        ], $this->url);
    }
}
