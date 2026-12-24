<?php

namespace App\Notifications;

use App\Models\StudentLeave;
use App\Support\NotificationText;
use Illuminate\Notifications\Notification;

/** Sent to the student's 1-to-1 teachers and the branch admins when a parent applies leave for a child. */
class StudentLeaveApplied extends Notification
{
    public function __construct(public StudentLeave $leave, public string $url, public int $makeups = 0)
    {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        $params = ['student' => $this->leave->student->name, 'dates' => $this->leave->dateRange(), 'reason' => $this->leave->reason];
        // Make-ups booked on those days have to be arranged again.
        if ($this->makeups) {
            return NotificationText::make(':student is on leave: :dates (:reason). :n make-up(s) booked on those days are back in To arrange.', $params + ['n' => $this->makeups],
                $notifiable->isAdmin() ? route('makeup.index') : $this->url);
        }
        if ($this->leave->covers === 'one_to_one' || $this->leave->covers === 'daycare') {
            return NotificationText::make(':student is on leave (:service): :dates (:reason)',
                $params + ['service' => $this->leave->covers === 'daycare' ? 'Daycare only' : '1-to-1 only'], $this->url, ['service']);
        }

        return NotificationText::make(':student is on leave: :dates (:reason)', $params, $this->url);
    }
}
