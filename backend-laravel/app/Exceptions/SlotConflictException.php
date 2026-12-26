<?php

namespace App\Exceptions;

class SlotConflictException extends ApiException
{
    public static function taken(): self
    {
        return new self('SLOT_TAKEN', __('Another student booked this time a moment ago.'), 409);
    }

    public static function studentBusy(): self
    {
        return new self('STUDENT_BUSY', __('You already have a session at this time.'), 409);
    }

    public static function overlapsAvailability(): self
    {
        return new self('AVAILABILITY_OVERLAP', __('This time overlaps another time in your calendar.'), 409);
    }

    public static function slotIsBooked(): self
    {
        return new self('SLOT_BOOKED', __('A student has booked this time. Cancel or move the session first.'), 409);
    }
}
