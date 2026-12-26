<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $uuid
 * @property int $course_id
 * @property int $uploader_id
 * @property string $name
 * @property string $extension
 * @property int $size
 * @property int $chunk_count
 * @property string|null $path
 * @property string|null $mime
 * @property string|null $sha256
 * @property CarbonImmutable|null $ready_at
 */
class CourseFile extends Model
{
    protected $fillable = ['uuid', 'course_id', 'uploader_id', 'name', 'extension', 'size', 'chunk_count', 'path', 'mime', 'sha256', 'ready_at'];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'chunk_count' => 'integer',
            'ready_at' => 'immutable_datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
