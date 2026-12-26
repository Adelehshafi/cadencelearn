<?php

namespace App\Jobs;

use App\Enums\NotificationStatus;
use App\Exceptions\SmsGatewayException;
use App\Models\NotificationJob;
use App\Services\PatternSmsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendSessionReminderJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    public function __construct(public readonly int $notificationId)
    {
        // Its own queue: a slow SMS provider must not hold up payments or recordings.
        $this->onQueue('sms');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return array_values(config()->array('cadence.sms.backoff_seconds'));
    }

    public function handle(PatternSmsService $sms): void
    {
        $notification = NotificationJob::query()->find($this->notificationId);

        // Cancelled or already sent while this job waited in the queue.
        if (! $notification || ! in_array($notification->status, [NotificationStatus::Sending, NotificationStatus::Retrying], true)) {
            return;
        }

        // A reminder that arrives after the class has started only confuses people.
        if (str_starts_with($notification->template, 'session.reminder') && $notification->booking()->firstOrFail()->starts_at->isPast()) {
            $notification->update(['status' => NotificationStatus::Cancelled, 'last_error' => 'session already started']);

            return;
        }

        $notification->increment('attempts');

        try {
            $id = $sms->send($notification);
        } catch (SmsGatewayException $e) {
            if (! $e->temporary) {
                $this->fail($e);

                return;
            }

            $notification->update(['status' => NotificationStatus::Retrying, 'last_error' => $e->getMessage()]);

            if ($e->retryAfter && $this->attempts() < $this->tries) {
                $this->release($e->retryAfter);

                return;
            }

            throw $e;
        }

        $notification->update(['status' => NotificationStatus::Sent, 'provider_message_id' => $id, 'last_error' => null]);
    }

    public function failed(?Throwable $e): void
    {
        NotificationJob::query()->whereKey($this->notificationId)->where('status', '!=', NotificationStatus::Sent)->update([
            'status' => NotificationStatus::Failed,
            'last_error' => $e instanceof SmsGatewayException ? $e->getMessage() : 'worker error',
        ]);
    }
}
