<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Exceptions\ApiException;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Iranian gateways usually send the browser back instead of posting a webhook. That return
 * address can be typed by anybody, so it proves nothing until verify() has asked the gateway.
 */
class ZarinpalGateway implements PaymentGateway
{
    /** 100: verified now. 101: this payment was already verified, which is what a page refresh gets. */
    private const PAID = [100, 101];

    public function start(Payment $payment, string $callbackUrl): string
    {
        $data = $this->call('request', [
            'amount' => $payment->amount,
            'currency' => 'IRT',
            'callback_url' => $callbackUrl,
            'description' => "Wallet top-up {$payment->reference}",
        ]);

        if (($data['code'] ?? null) !== 100 || ! is_string($data['authority'] ?? null)) {
            throw new ApiException('GATEWAY_REFUSED', __('The payment page could not be opened. No money was taken.'), 502);
        }

        $payment->update(['gateway_reference' => $data['authority']]);

        return config()->string('cadence.payment.zarinpal.base_url')."/pg/StartPay/{$data['authority']}";
    }

    public function verify(Payment $payment): bool
    {
        // Our stored amount is sent, never one from the browser.
        $data = $this->call('verify', ['amount' => $payment->amount, 'authority' => $payment->gateway_reference]);

        return in_array($data['code'] ?? null, self::PAID, true);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function call(string $method, array $body): array
    {
        try {
            $data = Http::timeout(15)->acceptJson()->post(
                config()->string('cadence.payment.zarinpal.base_url')."/pg/v4/payment/{$method}.json",
                ['merchant_id' => config()->string('cadence.payment.zarinpal.merchant_id'), ...$body],
            )->json('data');
        } catch (ConnectionException) {
            throw new ApiException('GATEWAY_UNREACHABLE', __('The payment gateway did not answer. Please try again.'), 503, [], ['Retry-After' => '30']);
        }

        return is_array($data) ? $data : [];
    }
}
