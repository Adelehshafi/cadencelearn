<?php

namespace App\Models;

use App\Enums\NotificationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $booking_id
 * @property string $template
 * @property array<string, string> $tokens
 * @property CarbonImmutable $send_at
 * @property NotificationStatus $status
 * @property int $attempts
 * @property string|null $provider_message_id
 * @property string|null $last_error
 */
class NotificationJob extends Model
{
    protected $fillable = ['user_id', 'booking_id', 'template', 'tokens', 'send_at', 'status', 'attempts', 'provider_message_id', 'last_error'];

    protected function casts(): array
    {
        return [
            'tokens' => 'array',
            'send_at' => 'immutable_datetime',
            'status' => NotificationStatus::class,
            'attempts' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
