<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A business-rule failure with a stable machine-readable code, so the client
 * can react to `code` and never has to parse a translated message.
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status,
        public readonly array $context = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['code' => $this->errorCode, 'message' => $this->getMessage(), ...$this->context], $this->status, $this->headers);
    }

    /** Expected outcomes are answers, not incidents: keep them out of the error log. */
    public function report(): bool
    {
        return true;
    }
}
