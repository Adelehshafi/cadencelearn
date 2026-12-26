<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\InstructorAvailability;
use App\Models\User;

class InstructorAvailabilityPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole(Role::Instructor);
    }

    public function delete(User $user, InstructorAvailability $slot): bool
    {
        return $user->hasRole(Role::Admin) || $user->id === $slot->instructor_id;
    }
}
