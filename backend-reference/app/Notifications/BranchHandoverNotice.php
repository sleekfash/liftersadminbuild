<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class BranchHandoverNotice extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $eventKey,
        private readonly string $title,
        private readonly string $message,
        private readonly int $handoverId,
        private readonly int $branchId,
        private readonly string $branchName,
        private readonly string $actionUrl,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'event_key' => $this->eventKey,
            'title' => $this->title,
            'message' => $this->message,
            'handover_id' => $this->handoverId,
            'branch_id' => $this->branchId,
            'branch_name' => $this->branchName,
            'action_url' => $this->actionUrl,
        ];
    }
}