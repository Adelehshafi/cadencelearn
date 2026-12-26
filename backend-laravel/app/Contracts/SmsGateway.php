<?php

namespace App\Contracts;

use App\Exceptions\SmsGatewayException;

interface SmsGateway
{
    /**
     * Send one approved pattern and return the provider's message id.
     *
     * @param  array<string, string>  $tokens
     *
     * @throws SmsGatewayException
     */
    public function sendPattern(string $phone, string $pattern, array $tokens): string;
}
