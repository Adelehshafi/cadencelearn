<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Course;
use App\Models\InstructorAvailability;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private InstructorAvailability $slot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-05 08:00:00');
        $this->course = $this->course();
        $this->slot = $this->slot($this->course);
    }

    private function book(User $student, ?InstructorAvailability $slot = null, ?string $key = null, int $price = self::PRICE): TestResponse
    {
        return $this->actingAs($student)->postJson('/api/v1/bookings', [
            'slot_id' => ($slot ?? $this->slot)->id, 'course_id' => $this->course->id, 'expected_price' => $price,
        ], ['Idempotency-Key' => $key ?? Str::random(32)]);
    }

    public function test_booking_pays_enrols_and_queues_reminders_together(): void
    {
        $student = $this->student();

        $this->book($student)->assertCreated()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.starts_at', '2027-01-10T10:00:00Z');

        $this->assertSame(2_000_000 - self::PRICE, $this->balance($student));
        $this->assertTrue($this->course->students()->whereKey($student->id)->exists());
        $this->assertDatabaseCount('classroom_sessions', 1);
        $this->assertDatabaseCount('notification_jobs', 4);
    }

    public function test_second_student_gets_409_and_is_not_charged(): void
    {
        $second = $this->student();
        $this->book($this->student())->assertCreated();

        $this->book($second)->assertConflict()->assertJsonPath('code', 'SLOT_TAKEN');
        $this->assertSame(2_000_000, $this->balance($second));
    }

    public function test_the_database_alone_refuses_a_second_live_booking(): void
    {
        $first = $this->booking(course: $this->course, start: '2027-01-11 10:00:00');

        $row = Arr::except((array) DB::table('bookings')->find($first->id), 'id');

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('bookings')->insert([...$row, 'code' => 'CL-OTHER', 'idempotency_key' => 'other']);
    }

    public function test_a_retry_with_the_same_key_returns_the_first_booking(): void
    {
        $student = $this->student();
        $first = $this->book($student, key: 'retry-key-0123456789')->assertCreated()->json('data.code');

        $this->book($student, key: 'retry-key-0123456789')->assertOk()->assertJsonPath('data.code', $first);
        $this->assertSame(2_000_000 - self::PRICE, $this->balance($student));
    }

    public function test_the_same_key_for_another_slot_is_refused(): void
    {
        $student = $this->student();
        $this->book($student, key: 'retry-key-0123456789')->assertCreated();

        $this->book($student, $this->slot($this->course, '2027-01-12 10:00:00'), 'retry-key-0123456789')
            ->assertUnprocessable()->assertJsonPath('code', 'IDEMPOTENCY_KEY_REUSED');
    }

    public function test_an_empty_wallet_gets_402_and_leaves_nothing_behind(): void
    {
        $this->book($this->student(balance: 100_000))->assertStatus(402)
            ->assertJsonPath('code', 'INSUFFICIENT_FUNDS')
            ->assertJsonPath('shortfall', 750_000);

        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseCount('notification_jobs', 0);
    }

    public function test_one_student_cannot_be_in_two_sessions_at_once(): void
    {
        $student = $this->student();
        $this->book($student)->assertCreated();
        $this->course = $this->course();

        $this->book($student, $this->slot($this->course, '2027-01-10 10:30:00'))->assertConflict()->assertJsonPath('code', 'STUDENT_BUSY');
    }

    public function test_a_changed_price_must_be_seen_first(): void
    {
        $this->book($this->student(), price: 500_000)->assertConflict()->assertJsonPath('current_price', self::PRICE);
    }

    public function test_invalid_requests_get_422_with_a_code(): void
    {
        $this->actingAs($this->student())->postJson('/api/v1/bookings', [])->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['errors' => ['slot_id', 'course_id', 'expected_price', 'idempotency_key']]);
    }

    public function test_an_early_cancel_refunds_everything_and_frees_the_slot(): void
    {
        $student = $this->student();
        $code = $this->book($student)->json('data.code');

        $this->deleteJson("/api/v1/bookings/{$code}")->assertOk()->assertJsonPath('data.refunded', self::PRICE);
        // A second click must not pay twice.
        $this->deleteJson("/api/v1/bookings/{$code}")->assertOk();

        $this->assertSame(2_000_000, $this->balance($student));
        $this->book($this->student())->assertCreated();
    }

    public function test_a_late_cancel_follows_the_policy_but_an_instructor_refunds_in_full(): void
    {
        $student = $this->student();
        $late = $this->booking($student, $this->course, '2027-01-05 18:00:00');
        $this->actingAs($student)->deleteJson("/api/v1/bookings/{$late->code}")->assertJsonPath('data.refunded', self::PRICE / 2);

        $other = $this->booking($student, $this->course, '2027-01-05 20:00:00');
        $this->actingAs($this->course->instructor()->firstOrFail())->deleteJson("/api/v1/bookings/{$other->code}")->assertJsonPath('data.refunded', self::PRICE);
    }

    public function test_rescheduling_moves_the_slot_and_the_reminders(): void
    {
        $student = $this->student();
        $code = $this->book($student)->json('data.code');
        $target = $this->slot($this->course, '2027-01-12 14:00:00');

        $this->patchJson("/api/v1/bookings/{$code}", ['slot_id' => $target->id])->assertOk()->assertJsonPath('data.starts_at', '2027-01-12T14:00:00Z');

        $this->assertNull($this->slot->booking()->first());
        $this->assertDatabaseHas('notification_jobs', ['template' => 'session.reminder.1h', 'status' => 'queued', 'send_at' => '2027-01-12 13:00:00']);
        $this->assertDatabaseHas('notification_jobs', ['template' => 'session.reminder.1h', 'status' => 'cancelled', 'send_at' => '2027-01-10 09:00:00']);
    }

    public function test_nobody_reaches_another_persons_booking(): void
    {
        $code = $this->booking(course: $this->course, start: '2027-01-11 10:00:00')->code;

        foreach ([$this->student(), $this->person(Role::Instructor)] as $stranger) {
            $this->actingAs($stranger)->getJson("/api/v1/bookings/{$code}")->assertForbidden();
            $this->deleteJson("/api/v1/bookings/{$code}")->assertForbidden();
            $this->postJson("/api/v1/bookings/{$code}/join")->assertForbidden();
            $this->assertSame([], $this->getJson('/api/v1/bookings')->json('data'));
        }

        $this->actingAs($this->person(Role::Admin))->getJson("/api/v1/bookings/{$code}")->assertOk();
    }

    public function test_an_instructor_manages_only_a_calendar_without_overlaps(): void
    {
        $instructor = $this->course->instructor()->firstOrFail();
        $this->actingAs($instructor);

        // 14:30 in Tehran is stored as 11:00 UTC.
        $this->postJson('/api/v1/availability', ['starts_at' => '2027-01-10T14:30:00+03:30', 'minutes' => 60])->assertCreated()->assertJsonPath('data.starts_at', '2027-01-10T11:00:00Z');
        $this->postJson('/api/v1/availability', ['starts_at' => '2027-01-10T14:00:00+03:30', 'minutes' => 45])->assertConflict()->assertJsonPath('code', 'AVAILABILITY_OVERLAP');

        $this->book($this->student())->assertCreated();
        $this->actingAs($instructor)->deleteJson("/api/v1/availability/{$this->slot->id}")->assertConflict()->assertJsonPath('code', 'SLOT_BOOKED');
        $this->actingAs($this->student())->postJson('/api/v1/availability', ['starts_at' => '2027-01-11T14:30:00+03:30', 'minutes' => 60])->assertForbidden();

        $this->getJson("/api/v1/instructors/{$instructor->id}/availability?from=2027-01-10")->assertOk()
            ->assertJsonPath('data.0.available', false)->assertJsonPath('data.1.available', true);
    }
}
