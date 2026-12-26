<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

class TopUpRequest extends ApiRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['amount' => ['required', 'integer', 'min:'.config()->integer('cadence.payment.min_topup'), 'max:'.config()->integer('cadence.payment.max_topup')]];
    }
}
