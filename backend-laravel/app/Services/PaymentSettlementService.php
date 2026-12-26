<?php

namespace App\Services;

use App\Models\Payment;
use App\Support\RowLock;
use Illuminate\Support\Facades\DB;

/** One door for every confirmed payment, whether a webhook or a callback brought the news. */
class PaymentSettlementService
{
    public function __construct(private readonly WalletService $wallets) {}

    /** @return bool true when this call credited the wallet, false when it was already settled */
    public function settle(Payment $payment): bool
    {
        $wallet = $this->wallets->walletOf($payment->user()->firstOrFail());

        return DB::transaction(function () use ($payment, $wallet): bool {
            $payment = RowLock::take($payment);

            if ($payment->paid_at !== null) {
                return false;
            }

            $this->wallets->credit($wallet, $payment->amount, 'topup', $payment->reference, "payment:{$payment->reference}");
            $payment->update(['paid_at' => now()]);

            return true;
        }, attempts: 3);
    }
}
