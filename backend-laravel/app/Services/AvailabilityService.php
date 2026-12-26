<?php

namespace App\Services;

use App\Exceptions\SlotConflictException;
use App\Models\InstructorAvailability;
use App\Models\User;
use App\Support\RowLock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AvailabilityService
{
    /** The instructor row is the lock, so two open tabs cannot add overlapping times. */
    public function open(User $instructor, CarbonImmutable $start, CarbonImmutable $end): InstructorAvailability
    {
        return DB::transaction(function () use ($instructor, $start, $end): InstructorAvailability {
            RowLock::take($instructor);

            $overlaps = InstructorAvailability::query()
                ->where('instructor_id', $instructor->id)
                ->where('starts_at', '<', $end)
                ->where('ends_at', '>', $start)
                ->exists();

            if ($overlaps) {
                throw SlotConflictException::overlapsAvailability();
            }

            return InstructorAvailability::create(['instructor_id' => $instructor->id, 'starts_at' => $start, 'ends_at' => $end]);
        }, attempts: 3);
    }

    public function close(InstructorAvailability $slot): void
    {
        DB::transaction(function () use ($slot): void {
            $slot = RowLock::take($slot);

            if ($slot->booking()->exists()) {
                throw SlotConflictException::slotIsBooked();
            }

            $slot->delete();
        }, attempts: 3);
    }
}
