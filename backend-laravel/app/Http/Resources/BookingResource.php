<?php

namespace App\Http\Resources;

use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Booking */
class BookingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'status' => $this->status->value,
            'course' => $this->whenLoaded('course', fn () => ['id' => $this->course_id, 'title' => $this->course->title]),
            'student' => $this->whenLoaded('student', fn () => ['id' => $this->student_id, 'name' => $this->student->name]),
            'instructor' => $this->whenLoaded('instructor', fn () => ['id' => $this->instructor_id, 'name' => $this->instructor->name]),
            'starts_at' => $this->starts_at->toIso8601ZuluString(),
            'ends_at' => $this->ends_at->toIso8601ZuluString(),
            'price' => $this->price,
            'refunded' => $this->refunded,
        ];
    }
}
