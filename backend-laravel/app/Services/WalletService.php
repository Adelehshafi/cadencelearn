<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Exceptions\InsufficientFundsException;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\RowLock;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * The only place that changes a balance. Every change writes one ledger row in the
 * same transaction, so the balance and its history can never disagree.
 */
class WalletService
{
    public function walletOf(User $user): Wallet
    {
        return Wallet::query()->firstOrCreate(['user_id' => $user->id])->refresh();
    }

    public function credit(Wallet $wallet, int $amount, string $type, string $reference, string $key): WalletTransaction
    {
        return $this->move($wallet, $this->positive($amount), $type, $reference, $key);
    }

    public function debit(Wallet $wallet, int $amount, string $type, string $reference, string $key): WalletTransaction
    {
        return $this->move($wallet, -$this->positive($amount), $type, $reference, $key);
    }

    /** Recompute the balance from the whole ledger. */
    public function isConsistent(Wallet $wallet): bool
    {
        $running = 0;

        foreach ($wallet->transactions()->orderBy('id')->lazyById(500) as $row) {
            $running += $row->amount;

            if ($row->balance_after !== $running) {
                return false;
            }
        }

        return $running === $wallet->refresh()->balance;
    }

    private function move(Wallet $wallet, int $amount, string $type, string $reference, string $key): WalletTransaction
    {
        return DB::transaction(function () use ($wallet, $amount, $type, $reference, $key): WalletTransaction {
            $wallet = RowLock::take($wallet);

            // The same movement may arrive twice; the second one changes nothing.
            if ($done = $wallet->transactions()->where('idempotency_key', $key)->first()) {
                if ($done->amount !== $amount || $done->type !== $type) {
                    throw new ApiException('IDEMPOTENCY_KEY_REUSED', __('This request key has already been used for something else.'), 422);
                }

                return $done;
            }

            // If somebody edited the balance by hand, stop here instead of building on a wrong number.
            if ($wallet->balance !== (int) ($wallet->transactions()->latest('id')->value('balance_after') ?? 0)) {
                throw new RuntimeException("Wallet {$wallet->id} does not match its ledger.");
            }

            if ($wallet->balance + $amount < 0) {
                throw InsufficientFundsException::short($wallet->balance, -$amount);
            }

            $wallet->balance += $amount;
            $wallet->save();

            return $wallet->transactions()->create([
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $wallet->balance,
                'reference' => $reference,
                'idempotency_key' => $key,
            ]);
        }, attempts: 3);
    }

    private function positive(int $amount): int
    {
        return $amount > 0 ? $amount : throw new InvalidArgumentException('Amounts are positive whole tomans.');
    }
}
