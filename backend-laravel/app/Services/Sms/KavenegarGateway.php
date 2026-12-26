<?php

namespace App\Services\Sms;

use App\Contracts\SmsGateway;
use App\Exceptions\SmsGatewayException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Kavenegar "verify/lookup". A FarazSMS or SMS.ir adapter implements the same one method. */
class KavenegarGateway implements SmsGateway
{
    public function __construct(private readonly string $key) {}

    public function sendPattern(string $phone, string $pattern, array $tokens): string
    {
        try {
            $response = Http::asForm()->timeout(10)->connectTimeout(5)
                ->post("https://api.kavenegar.com/v1/{$this->key}/verify/lookup.json", ['receptor' => $phone, 'template' => $pattern, ...$tokens]);
        } catch (ConnectionException) {
            // The original message contains the URL, and the URL contains the key.
            throw SmsGatewayException::temporary('gateway unreachable');
        }

        $status = (int) ($response->json('return.status') ?? $response->status());

        return match (true) {
            $status === 200 => (string) $response->json('entries.0.messageid'),
            // 409 is Kavenegar's own "server busy, try later".
            $status === 429, $status === 409 => throw SmsGatewayException::temporary("gateway busy ({$status})", (int) $response->header('Retry-After') ?: 60),
            $status >= 500 => throw SmsGatewayException::temporary("gateway error ({$status})"),
            // 418 no credit, 411 bad number, 422 bad characters, 424 pattern not approved.
            default => throw SmsGatewayException::permanent("gateway refused ({$status})"),
        };
    }
}
