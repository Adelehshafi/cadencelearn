<?php

namespace App\Exceptions;

class InsufficientFundsException extends ApiException
{
    public static function short(int $balance, int $needed): self
    {
        return new self('INSUFFICIENT_FUNDS', __('Your wallet balance is not enough for this session.'), 402, [
            'balance' => $balance,
            'needed' => $needed,
            'shortfall' => $needed - $balance,
        ]);
    }
}
