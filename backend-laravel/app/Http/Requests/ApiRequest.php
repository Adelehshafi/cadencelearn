<?php

namespace App\Http\Requests;

use App\Exceptions\ApiException;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/** Every invalid request answers 422 with the same machine-readable shape. */
abstract class ApiRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): never
    {
        throw new ApiException('VALIDATION_FAILED', $validator->errors()->first(), 422, ['errors' => $validator->errors()->toArray()]);
    }
}
