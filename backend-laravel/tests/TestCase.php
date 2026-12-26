<?php

namespace Tests;

use App\Enums\Role;
use App\Models\Booking;
use App\Models\Course;
use App\Models\InstructorAvailability;
use App\Models\User;
use App\Services\BookingService;
use App\Services\WalletService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected const PRICE = 850_000;

    protected function person(Role $role, int $balance = 0): User
    {
        $user = User::factory()->role($role)->create();

        if ($balance > 0) {
            $wallets = app(WalletService::class);
            $wallets->credit($wallets->walletOf($user), $balance, 'topup', 'TEST', 'test-opening');
        }

        return $user;
    }

    protected function student(int $balance = 2_000_000): User
    {
        return $this->person(Role::Student, $balance);
    }

    protected function course(?User $instructor = null): Course
    {
        return Course::create([
            'instructor_id' => ($instructor ?? $this->person(Role::Instructor))->id,
            'title' => 'IELTS Speaking',
            'session_price' => self::PRICE,
        ]);
    }

    protected function slot(Course $course, string $start = '2027-01-10 10:00:00'): InstructorAvailability
    {
        $start = CarbonImmutable::parse($start, 'UTC');

        return InstructorAvailability::create(['instructor_id' => $course->instructor_id, 'starts_at' => $start, 'ends_at' => $start->addHour()]);
    }

    protected function booking(?User $student = null, ?Course $course = null, string $start = '2027-01-10 10:00:00'): Booking
    {
        $course ??= $this->course();

        return app(BookingService::class)->book($student ?? $this->student(), $this->slot($course, $start), $course, self::PRICE, Str::random(32));
    }

    protected function balance(User $user): int
    {
        return app(WalletService::class)->walletOf($user)->balance;
    }
}
