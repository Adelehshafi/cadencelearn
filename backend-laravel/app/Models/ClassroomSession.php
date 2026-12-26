<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $booking_id
 * @property string $meeting_id
 * @property string|null $record_id
 * @property CarbonImmutable|null $recorded_at
 */
class ClassroomSession extends Model
{
    protected $fillable = ['booking_id', 'meeting_id', 'record_id', 'recorded_at'];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
