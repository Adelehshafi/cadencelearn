<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $wallet_id
 * @property string $type
 * @property int $amount
 * @property int $balance_after
 * @property string $reference
 * @property string $idempotency_key
 * @property CarbonImmutable $created_at
 */
class WalletTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['wallet_id', 'type', 'amount', 'balance_after', 'reference', 'idempotency_key'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'balance_after' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** Corrections are new rows. The database triggers refuse changes too. */
    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('wallet_transactions is append-only');

        static::updating($refuse);
        static::deleting($refuse);
    }
}
