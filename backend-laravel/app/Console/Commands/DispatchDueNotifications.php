<?php

namespace App\Console\Commands;

use App\Enums\NotificationStatus;
use App\Jobs\SendSessionReminderJob;
use App\Models\NotificationJob;
use Illuminate\Console\Command;

class DispatchDueNotifications extends Command
{
    protected $signature = 'notifications:dispatch-due';

    protected $description = 'Hand every message whose time has come to the SMS queue';

    public function handle(): int
    {
        $count = 0;

        NotificationJob::query()->where('status', NotificationStatus::Queued)->where('send_at', '<=', now())->eachById(function (NotificationJob $job) use (&$count): void {
            // Claim the row in one statement, so two schedulers cannot send it twice.
            $claimed = NotificationJob::query()->whereKey($job->id)->where('status', NotificationStatus::Queued)->update(['status' => NotificationStatus::Sending]);

            if ($claimed === 1) {
                SendSessionReminderJob::dispatch($job->id);
                $count++;
            }
        }, 200);

        // A worker that died mid-send may or may not have sent the message. A person decides, not a loop.
        NotificationJob::query()->where('status', NotificationStatus::Sending)->where('updated_at', '<', now()->subHour())
            ->update(['status' => NotificationStatus::Failed, 'last_error' => 'no answer from worker']);

        $this->info("{$count} messages handed to the queue.");

        return self::SUCCESS;
    }
}
