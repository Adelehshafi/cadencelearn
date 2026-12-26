<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $course_id
 * @property string $title
 * @property list<array{at: int, term: string, text: string}> $segments
 */
class Lesson extends Model
{
    protected $fillable = ['course_id', 'title', 'segments'];

    protected function casts(): array
    {
        return [
            'segments' => 'array',
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
