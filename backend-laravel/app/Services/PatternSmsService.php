<?php

namespace App\Services;

use App\Contracts\SmsGateway;
use App\Exceptions\SmsGatewayException;
use App\Models\NotificationJob;

/**
 * Sends approved patterns on the service line. Promotional messages are blocked for many
 * numbers; service patterns are not, which is what a class reminder needs.
 */
class PatternSmsService
{
    /** Words a provider accepts in each token. Kavenegar rejects the whole message above this. */
    private const SPACES = ['token' => 0, 'token2' => 0, 'token3' => 0, 'token10' => 5, 'token20' => 8];

    public function __construct(private readonly SmsGateway $gateway) {}

    public function send(NotificationJob $job): string
    {
        $phone = $job->user()->firstOrFail()->phone;
        $pattern = config()->array('cadence.sms.patterns')[$job->template] ?? null;

        if (! $phone || ! is_string($pattern)) {
            throw SmsGatewayException::permanent($phone ? 'pattern not configured' : 'no phone number');
        }

        $tokens = [];

        foreach ($job->tokens as $name => $value) {
            $tokens[$name] = $this->fit($value, self::SPACES[$name] ?? 0);
        }

        return $this->gateway->sendPattern($phone, $pattern, $tokens);
    }

    /** Extra spaces become half-spaces, which look right in Persian and pass the provider's check. */
    private function fit(string $value, int $spaces): string
    {
        $words = preg_split('/\s+/u', trim($value)) ?: [];
        $head = implode(' ', array_slice($words, 0, $spaces + 1));
        $tail = array_slice($words, $spaces + 1);

        return mb_substr($tail ? $head."\u{200C}".implode("\u{200C}", $tail) : $head, 0, 100);
    }
}
