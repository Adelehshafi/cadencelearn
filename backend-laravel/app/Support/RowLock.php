<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/** Lock one row until the surrounding transaction ends, and read it fresh. */
class RowLock
{
    /**
     * @template T of Model
     *
     * @param  T  $row
     * @return T
     */
    public static function take(Model $row): Model
    {
        // SQLite ignores FOR UPDATE. A write that changes nothing takes its lock instead,
        // so the same code can be tested on SQLite and run on MySQL or PostgreSQL.
        if ($row->getConnection()->getDriverName() === 'sqlite') {
            $row->newQuery()->whereKey($row->getKey())->toBase()->update([$row->getKeyName() => $row->getKey()]);
        }

        /** @var T */
        return $row->newQuery()->whereKey($row->getKey())->lockForUpdate()->firstOrFail();
    }
}
