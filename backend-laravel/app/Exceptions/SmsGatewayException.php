<?php

namespace App\Exceptions;

use RuntimeException;

/** Carries only a short reason: gateway URLs contain the API key and must never reach a log. */
class SmsGatewayException extends RuntimeException
{
    private function __construct(string $reason, public readonly bool $temporary, public readonly ?int $retryAfter = null)
    {
        parent::__construct($reason);
    }

    public static function temporary(string $reason, ?int $retryAfter = null): self
    {
        return new self($reason, true, $retryAfter);
    }

    /** Trying again would fail the same way: a wrong number, an unapproved pattern, no credit. */
    public static function permanent(string $reason): self
    {
        return new self($reason, false);
    }
}
