<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Booking;
use App\Models\User;

/** Changing the code in the address never opens somebody else's session. */
class BookingPolicy
{
    public function view(User $user, Booking $booking): bool
    {
        return $user->hasRole(Role::Admin) || $this->moderate($user, $booking) || $user->id === $booking->student_id;
    }

    public function update(User $user, Booking $booking): bool
    {
        return $this->view($user, $booking);
    }

    /** Runs the classroom: mute, record, end. */
    public function moderate(User $user, Booking $booking): bool
    {
        return $user->hasRole(Role::Admin) || ($user->hasRole(Role::Instructor) && $user->id === $booking->instructor_id);
    }
}
