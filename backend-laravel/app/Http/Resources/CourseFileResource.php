<?php

namespace App\Http\Resources;

use App\Models\CourseFile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CourseFile */
class CourseFileResource extends JsonResource
{
    /** @return array<string, mixed> The storage path is never part of an answer. */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'size' => $this->size,
            'chunk_count' => $this->chunk_count,
            'chunk_bytes' => config('cadence.media.chunk_bytes'),
            'sha256' => $this->sha256,
            'ready' => $this->ready_at !== null,
        ];
    }
}
