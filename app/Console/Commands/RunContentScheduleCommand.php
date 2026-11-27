<?php

namespace App\Console\Commands;

use App\Services\Content\ContentDispatchService;
use App\Services\Content\WebinarService;
use Illuminate\Console\Command;

class RunContentScheduleCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'pcms:dispatch-content';

    /**
     * @var string
     */
    protected $description = 'Dispatch due scheduled announcements and process Webinar reminders';

    public function handle(
        ContentDispatchService $contentService,
        WebinarService $webinarService,
    ): int {
        $messagesDispatched = $contentService->dispatchDueMessages();
        $remindersSent = $webinarService->processDueReminders();

        $this->info("Dispatched {$messagesDispatched} scheduled messages; sent {$remindersSent} webinar reminders.");

        return self::SUCCESS;
    }
}
