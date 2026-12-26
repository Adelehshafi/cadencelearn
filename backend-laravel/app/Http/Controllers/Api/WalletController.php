<?php

namespace App\Http\Controllers\Api;

use App\Contracts\PaymentGateway;
use App\Http\Controllers\Controller;
use App\Http\Requests\TopUpRequest;
use App\Models\Payment;
use App\Models\WalletTransaction;
use App\Services\PaymentSettlementService;
use App\Services\PaymentWebhookService;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WalletController extends Controller
{
    public function show(Request $request, WalletService $wallets): JsonResponse
    {
        $wallet = $wallets->walletOf($this->user($request));

        return response()->json(['data' => [
            'balance' => $wallet->balance,
            'transactions' => $wallet->transactions()->latest('id')->limit(50)->get()->map(fn (WalletTransaction $row): array => [
                'type' => $row->type,
                'amount' => $row->amount,
                'balance_after' => $row->balance_after,
                'reference' => $row->reference,
                'created_at' => $row->created_at->toIso8601ZuluString(),
            ]),
        ]]);
    }

    public function topUp(TopUpRequest $request, PaymentGateway $gateway): JsonResponse
    {
        $payment = Payment::create([
            'user_id' => $this->user($request)->id,
            'reference' => 'PAY-'.Str::upper(Str::random(12)),
            'amount' => $request->integer('amount'),
        ]);

        return response()->json(['data' => ['reference' => $payment->reference, 'redirect_url' => $gateway->start($payment, route('payments.callback'))]], 201);
    }

    /** The browser comes back here from the gateway. Only verify() decides whether money moved. */
    public function callback(Request $request, PaymentGateway $gateway, PaymentSettlementService $settlement): JsonResponse
    {
        $payment = Payment::query()->where('gateway_reference', $request->string('Authority')->toString())->firstOrFail();

        if ($payment->paid_at === null && ! $gateway->verify($payment)) {
            return response()->json(['code' => 'PAYMENT_NOT_VERIFIED', 'message' => __('The payment was not completed. Your balance has not changed.')], 402);
        }

        return response()->json(['data' => ['reference' => $payment->reference, 'status' => $settlement->settle($payment) ? 'credited' : 'already_credited']]);
    }

    public function webhook(Request $request, PaymentWebhookService $webhooks): JsonResponse
    {
        return response()->json(['status' => $webhooks->handle(
            // The signature covers the exact bytes, so the raw body is checked and not the parsed input.
            $request->getContent(),
            (string) $request->header('X-Timestamp'),
            (string) $request->header('X-Signature'),
        )]);
    }
}
