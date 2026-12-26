<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Exceptions\ApiException;
use App\Exceptions\SlotConflictException;
use App\Models\Booking;
use App\Models\ClassroomSession;
use App\Models\Course;
use App\Models\InstructorAvailability;
use App\Models\User;
use App\Support\RowLock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lock order everywhere: slots (lowest id first), then the booking, then the wallet.
 * One order means two requests can wait for each other but never deadlock.
 *
 * Inside each transaction all locks are taken before the first ordinary read. On MySQL
 * the first ordinary read freezes the view of the data, so reading earlier could miss
 * what the previous lock holder has just written.
 */
class BookingService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly ReminderScheduler $reminders,
    ) {}

    /**
     * Book one slot, pay for it, and queue its messages: all of it, or none of it.
     *
     * Two layers stop a double booking. The row lock makes requests for one slot queue
     * up, and the unique rule on `active_slot_id` still refuses the second one if some
     * other code path forgets the lock.
     */
    public function book(User $student, InstructorAvailability $slot, Course $course, int $expectedPrice, string $key): Booking
    {
        $hash = hash('sha256', "{$slot->id}|{$course->id}|{$expectedPrice}");

        // A retry after a lost connection gets the first booking back, not a second charge.
        if ($existing = $this->replay($student, $key, $hash)) {
            return $existing;
        }

        $wallet = $this->wallets->walletOf($student);

        try {
            return DB::transaction(function () use ($student, $slot, $course, $expectedPrice, $key, $hash, $wallet): Booking {
                $slot = RowLock::take($slot);
                $wallet = RowLock::take($wallet);

                // The same request may have finished while this one was waiting.
                if ($existing = $this->replay($student, $key, $hash)) {
                    return $existing;
                }

                $course->refresh();
                $this->assertBookable($slot, $course);
                $this->assertStudentIsFree($student, $slot);

                // Never charge a price the student has not seen.
                if ($course->session_price !== $expectedPrice) {
                    throw new ApiException('PRICE_CHANGED', __('The price has changed. Please review it and book again.'), 409, ['current_price' => $course->session_price]);
                }

                $booking = Booking::create([
                    'code' => 'CL-'.Str::upper(Str::random(8)),
                    'active_slot_id' => $slot->id,
                    'course_id' => $course->id,
                    'student_id' => $student->id,
                    'instructor_id' => $slot->instructor_id,
                    'starts_at' => $slot->starts_at,
                    'ends_at' => $slot->ends_at,
                    'price' => $course->session_price,
                    'status' => BookingStatus::Confirmed,
                    'idempotency_key' => $key,
                    'request_hash' => $hash,
                ]);

                if ($course->session_price > 0) {
                    $this->wallets->debit($wallet, $course->session_price, 'booking', $booking->code, "booking:{$booking->code}");
                }

                $course->students()->syncWithoutDetaching([$student->id]);
                ClassroomSession::create(['booking_id' => $booking->id, 'meeting_id' => 'cl-'.Str::lower(Str::random(24))]);
                $this->reminders->confirmed($booking);

                return $booking;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $e) {
            // Lost the race on the request key: hand back the winner's booking.
            if ($existing = $this->replay($student, $key, $hash)) {
                return $existing;
            }

            throw Booking::query()->where('active_slot_id', $slot->id)->exists() ? SlotConflictException::taken() : $e;
        }
    }

    /** Instructors and admins always refund in full. Students get the policy for how early they cancel. */
    public function cancel(User $actor, Booking $booking): Booking
    {
        $wallet = $this->wallets->walletOf($booking->student()->firstOrFail());

        return DB::transaction(function () use ($actor, $booking, $wallet): Booking {
            $booking = $this->lockWithSlots($booking);
            $wallet = RowLock::take($wallet);

            // A second click finds the work done and changes nothing.
            if ($booking->status === BookingStatus::Cancelled) {
                return $booking;
            }

            $this->assertNotStarted($booking);

            $percent = $actor->hasRole(Role::Student) && now()->diffInHours($booking->starts_at) < config()->integer('cadence.booking.free_cancel_hours')
                ? config()->integer('cadence.booking.late_refund_percent')
                : 100;
            $refund = intdiv($booking->price * $percent, 100);

            if ($refund > 0) {
                $this->wallets->credit($wallet, $refund, 'refund', $booking->code, "refund:{$booking->code}");
            }

            $booking->update(['status' => BookingStatus::Cancelled, 'active_slot_id' => null, 'refunded' => $refund]);
            $this->reminders->cancelled($booking);

            return $booking;
        }, attempts: 3);
    }

    public function reschedule(User $actor, Booking $booking, InstructorAvailability $target): Booking
    {
        $wallet = $this->wallets->walletOf($booking->student()->firstOrFail());

        return DB::transaction(function () use ($actor, $booking, $target, $wallet): Booking {
            $booking = $this->lockWithSlots($booking, $target);
            RowLock::take($wallet);
            $target->refresh();

            if ($booking->status === BookingStatus::Cancelled) {
                throw new ApiException('BOOKING_CANCELLED', __('This session has been cancelled.'), 409);
            }

            if ($booking->active_slot_id === $target->id) {
                return $booking;
            }

            $this->assertNotStarted($booking);

            if ($actor->hasRole(Role::Student) && now()->diffInHours($booking->starts_at) < config()->integer('cadence.booking.free_cancel_hours')) {
                throw new ApiException('TOO_LATE_TO_MOVE', __('Sessions can be moved up to :hours hours before they start.', ['hours' => config()->integer('cadence.booking.free_cancel_hours')]), 409);
            }

            $this->assertBookable($target, $booking->course()->firstOrFail());
            $this->assertStudentIsFree($booking->student()->firstOrFail(), $target, $booking);

            $booking->update(['active_slot_id' => $target->id, 'starts_at' => $target->starts_at, 'ends_at' => $target->ends_at]);
            $this->reminders->confirmed($booking);

            return $booking;
        }, attempts: 3);
    }

    private function lockWithSlots(Booking $booking, ?InstructorAvailability $target = null): Booking
    {
        $seen = $booking->active_slot_id;
        $ids = array_unique(array_filter([$seen, $target?->id]));
        sort($ids);

        foreach ($ids as $id) {
            RowLock::take((new InstructorAvailability)->forceFill(['id' => $id]));
        }

        $booking = RowLock::take($booking);

        // Somebody moved it between our read and our lock, so the wrong slot is locked.
        if ($booking->active_slot_id !== $seen && $booking->active_slot_id !== null) {
            throw new ApiException('BOOKING_CHANGED', __('This session was just changed. Reload and try again.'), 409);
        }

        return $booking;
    }

    private function assertBookable(InstructorAvailability $slot, Course $course): void
    {
        if ($course->instructor_id !== $slot->instructor_id) {
            throw new ApiException('WRONG_INSTRUCTOR', __('This time belongs to another instructor.'), 422);
        }

        if ($slot->starts_at->isPast()) {
            throw new ApiException('SLOT_IN_PAST', __('This time has passed.'), 422);
        }

        if ($slot->booking()->exists()) {
            throw SlotConflictException::taken();
        }
    }

    private function assertStudentIsFree(User $student, InstructorAvailability $slot, ?Booking $except = null): void
    {
        $busy = Booking::query()
            ->where('student_id', $student->id)
            ->where('status', BookingStatus::Confirmed)
            ->where('starts_at', '<', $slot->ends_at)
            ->where('ends_at', '>', $slot->starts_at)
            ->when($except, fn ($query) => $query->whereKeyNot($except?->id))
            ->exists();

        if ($busy) {
            throw SlotConflictException::studentBusy();
        }
    }

    private function assertNotStarted(Booking $booking): void
    {
        if ($booking->starts_at->isPast()) {
            throw new ApiException('SESSION_STARTED', __('This session has already started.'), 409);
        }
    }

    private function replay(User $student, string $key, string $hash): ?Booking
    {
        $booking = Booking::query()->where('student_id', $student->id)->where('idempotency_key', $key)->first();

        if ($booking && ! hash_equals($booking->request_hash, $hash)) {
            throw new ApiException('IDEMPOTENCY_KEY_REUSED', __('This request key has already been used for something else.'), 422);
        }

        return $booking;
    }
}
