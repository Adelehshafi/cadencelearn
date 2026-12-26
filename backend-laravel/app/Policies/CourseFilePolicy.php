<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Course;
use App\Models\CourseFile;
use App\Models\User;

class CourseFilePolicy
{
    public function viewAny(User $user, Course $course): bool
    {
        return $this->manage($user, $course) || $course->students()->whereKey($user->id)->exists();
    }

    public function manage(User $user, Course $course): bool
    {
        return $user->hasRole(Role::Admin) || ($user->hasRole(Role::Instructor) && $user->id === $course->instructor_id);
    }

    public function view(User $user, CourseFile $file): bool
    {
        return $this->viewAny($user, $file->course()->firstOrFail());
    }

    public function update(User $user, CourseFile $file): bool
    {
        return $this->manage($user, $file->course()->firstOrFail());
    }

    public function delete(User $user, CourseFile $file): bool
    {
        return $this->update($user, $file);
    }
}
