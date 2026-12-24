<?php

namespace App\Notifications;

use App\Models\StudentLeave;
use App\Support\NotificationText;
use Illuminate\Notifications\Notification;

/**
 * Sent to the branch admins, and the teachers of make-ups that go with it, when a parent cancels a child's leave.
 * $cancelled: make-ups and deductions taken away with it; $kept: already taught or deducted, for the admin to check.
 */
class StudentLeaveCancelled extends Notification
{
    public function __construct(public StudentLeave $leave, public int $cancelled, public int $kept)
    {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        $params = ['student' => $this->leave->student->name, 'dates' => $this->leave->dateRange(), 'n' => $this->cancelled, 'kept' => $this->kept];
        if ($this->kept && $notifiable->isAdmin()) {
            return NotificationText::make(':student is not on leave any more: :dates. :n make-up(s) or deduction(s) cancelled, :kept already taught or deducted: please check them in Make-up classes.',
                $params, route('makeup.index', ['status' => 'all', 'reason' => 'student_leave', 'month' => $this->leave->start_date->format('Y-m')]));
        }

        return $this->cancelled
            ? NotificationText::make(':student is not on leave any more: :dates. :n make-up(s) or deduction(s) cancelled.', $params, route('dashboard'))
            : NotificationText::make(':student is not on leave any more: :dates', $params, route('dashboard'));
    }
}
