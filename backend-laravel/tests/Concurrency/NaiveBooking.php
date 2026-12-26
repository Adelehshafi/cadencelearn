<?php

namespace Tests\Concurrency;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Course;
use App\Models\InstructorAvailability;
use App\Models\User;
use Illuminate\Support\Str;

/** The common mistake: look first, write later, with nothing holding the slot in between. */
class NaiveBooking
{
    public static function book(User $student, InstructorAvailability $slot, Course $course): bool
    {
        if (Booking::query()->where('starts_at', $slot->starts_at)->where('instructor_id', $slot->instructor_id)->exists()) {
            return false;
        }

        usleep(150_000); // charging a wallet, building a page, a slow disk

        Booking::create([
            'code' => Str::random(12), 'active_slot_id' => null, 'course_id' => $course->id, 'student_id' => $student->id, 'instructor_id' => $slot->instructor_id,
            'starts_at' => $slot->starts_at, 'ends_at' => $slot->ends_at, 'price' => 0, 'status' => BookingStatus::Confirmed, 'idempotency_key' => Str::random(32), 'request_hash' => '',
        ]);

        return true;
    }
}
