<?php

namespace App\Console\Commands;

use App\Services\BranchHandoverService;
use Illuminate\Console\Command;

class SendHandoverReminders extends Command
{
    protected $signature = 'handovers:send-reminders';
    protected $description = 'Send due handover decision reminders and administrator escalations.';

    public function handle(BranchHandoverService $service): int
    {
        $sent = $service->sendDueReminders();
        $this->info("Processed handover reminders; {$sent} new in-app notifications were created.");

        return self::SUCCESS;
    }
}