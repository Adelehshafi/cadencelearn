<?php

namespace App\Http\Requests;

use App\Models\InstructorAvailability;
use Illuminate\Contracts\Validation\ValidationRule;

class OpenSlotRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', InstructorAvailability::class) === true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            // The offset is required: "14:00" without one means a different hour to every reader.
            'starts_at' => 'required|date_format:Y-m-d\TH:i:sP|after:now',
            'minutes' => 'required|integer|between:15,240',
        ];
    }
}
