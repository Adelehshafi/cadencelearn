<?php

namespace App\Http\Requests;

use App\Models\Course;
use App\Models\CourseFile;
use Illuminate\Contracts\Validation\ValidationRule;

class BeginUploadRequest extends ApiRequest
{
    public function authorize(): bool
    {
        $course = $this->route('course');

        return $course instanceof Course && $this->user()?->can('manage', [CourseFile::class, $course]) === true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['name' => 'required|string|max:200', 'size' => 'required|integer|min:1'];
    }
}
