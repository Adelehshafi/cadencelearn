<?php

namespace App\Console\Commands;

use App\Models\Wallet;
use App\Services\WalletService;
use Illuminate\Console\Command;

class AuditWallets extends Command
{
    protected $signature = 'wallets:audit';

    protected $description = 'Recompute every balance from its ledger and report any difference';

    public function handle(WalletService $wallets): int
    {
        $wrong = Wallet::query()->lazyById(200)->reject(fn (Wallet $wallet): bool => $wallets->isConsistent($wallet))->pluck('id')->all();

        if ($wrong) {
            $this->error('Wallets that do not match their ledger: '.implode(', ', $wrong));

            return self::FAILURE;
        }

        $this->info('Every balance matches its ledger.');

        return self::SUCCESS;
    }
}
