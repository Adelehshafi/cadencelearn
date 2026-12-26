<?php

namespace App\Contracts;

use App\Models\Payment;

interface PaymentGateway
{
    /** Open a payment at the gateway, remember its reference, and return the page the student goes to. */
    public function start(Payment $payment, string $callbackUrl): string;

    /** Ask the gateway, server to server, whether this exact amount was paid. */
    public function verify(Payment $payment): bool;
}
