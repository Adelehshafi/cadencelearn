<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $code
 * @property int|null $active_slot_id
 * @property int $course_id
 * @property int $student_id
 * @property int $instructor_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property int $price
 * @property int $refunded
 * @property BookingStatus $status
 * @property string $request_hash
 */
class Booking extends Model
{
    protected $fillable = ['code', 'active_slot_id', 'course_id', 'student_id', 'instructor_id', 'starts_at', 'ends_at', 'price', 'refunded', 'status', 'idempotency_key', 'request_hash'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'price' => 'integer',
            'refunded' => 'integer',
            'status' => BookingStatus::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /** @return BelongsTo<User, $this> */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    /** @return HasOne<ClassroomSession, $this> */
    public function classroom(): HasOne
    {
        return $this->hasOne(ClassroomSession::class);
    }

    /** @return HasMany<NotificationJob, $this> */
    public function notifications(): HasMany
    {
        return $this->hasMany(NotificationJob::class);
    }
}
