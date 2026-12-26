<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/** For gateways that push signed events. Callback-style gateways go through ZarinpalGateway. */
class PaymentWebhookService
{
    public function __construct(private readonly PaymentSettlementService $settlement) {}

    /** @return 'processed'|'duplicate_ignored'|'ignored' */
    public function handle(string $rawBody, string $timestamp, string $signature): string
    {
        $this->assertSigned($rawBody, $timestamp, $signature);

        $event = json_decode($rawBody, true);

        if (! is_array($event) || ! is_string($event['id'] ?? null) || ! is_string($event['type'] ?? null) || strlen($event['id']) > 96) {
            throw new ApiException('WEBHOOK_MALFORMED', __('The event is not valid.'), 422);
        }

        return DB::transaction(function () use ($event, $rawBody): string {
            // The unique rule decides, not a "have we seen this?" query that two requests can both pass.
            // If anything below fails, this row rolls back too and the gateway's retry starts clean.
            $isNew = DB::table('payment_webhooks')->insertOrIgnore([
                'idempotency_key' => $event['id'],
                'type' => mb_substr($event['type'], 0, 48),
                'payment_reference' => is_string($event['reference'] ?? null) ? mb_substr($event['reference'], 0, 64) : null,
                'payload_hash' => hash('sha256', $rawBody),
            ]);

            if ($isNew === 0) {
                return 'duplicate_ignored';
            }

            if ($event['type'] !== 'payment.succeeded') {
                return 'ignored';
            }

            $payment = Payment::query()->where('reference', $event['reference'] ?? '')->first()
                ?? throw new ApiException('PAYMENT_UNKNOWN', __('This payment was not started here.'), 422);

            if (($event['amount'] ?? null) !== $payment->amount) {
                throw new ApiException('AMOUNT_MISMATCH', __('The paid amount does not match.'), 422);
            }

            return $this->settlement->settle($payment) ? 'processed' : 'duplicate_ignored';
        }, attempts: 3);
    }

    private function assertSigned(string $rawBody, string $timestamp, string $signature): void
    {
        $secret = config()->string('cadence.payment.webhook_secret');
        $fresh = ctype_digit($timestamp) && abs(now()->getTimestamp() - (int) $timestamp) <= config()->integer('cadence.payment.webhook_tolerance_seconds');

        // An empty secret must close the door, not open it. hash_equals() takes the same time for
        // every wrong guess, so the signature cannot be found letter by letter.
        if ($secret === '' || ! $fresh || ! hash_equals(hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret), $signature)) {
            throw new ApiException('SIGNATURE_INVALID', __('The signature is not valid.'), 401);
        }
    }
}
