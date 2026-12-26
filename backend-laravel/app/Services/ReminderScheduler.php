<?php

namespace App\Services;

use App\Enums\NotificationStatus;
use App\Models\Booking;
use App\Models\NotificationJob;
use App\Support\Jalali;
use Carbon\CarbonImmutable;

/**
 * Writes messages as rows in the caller's transaction (an outbox). A booking that rolls
 * back sends nothing, and a moved or cancelled session never sends its old reminders.
 */
class ReminderScheduler
{
    public function confirmed(Booking $booking): void
    {
        $this->dropPending($booking);
        $this->queue($booking, 'booking.confirmed', now()->toImmutable());

        /** @var array<string, int> $reminders */
        $reminders = config()->array('cadence.booking.reminders');

        foreach ($reminders as $template => $minutes) {
            $sendAt = $booking->starts_at->subMinutes($minutes);

            if ($sendAt->isFuture()) {
                $this->queue($booking, $template, $sendAt);
            }
        }
    }

    public function cancelled(Booking $booking): void
    {
        $this->dropPending($booking);
        $this->queue($booking, 'booking.cancelled', now()->toImmutable());
    }

    public function recordingReady(Booking $booking): void
    {
        $this->queue($booking, 'recording.ready', now()->toImmutable());
    }

    private function dropPending(Booking $booking): void
    {
        NotificationJob::query()
            ->where('booking_id', $booking->id)
            ->whereIn('status', [NotificationStatus::Queued, NotificationStatus::Retrying])
            ->update(['status' => NotificationStatus::Cancelled]);
    }

    private function queue(Booking $booking, string $template, CarbonImmutable $sendAt): void
    {
        $start = $booking->starts_at->setTimezone(config()->string('cadence.display_timezone'));

        NotificationJob::create([
            'user_id' => $booking->student_id,
            'booking_id' => $booking->id,
            'template' => $template,
            'tokens' => [
                'token' => Jalali::format($start),
                'token2' => $start->format('H:i'),
                'token10' => $booking->student()->firstOrFail()->name,
                'token20' => $booking->course()->firstOrFail()->title,
            ],
            'send_at' => $sendAt,
            'status' => NotificationStatus::Queued,
        ]);
    }
}
