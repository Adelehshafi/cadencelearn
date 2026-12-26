<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('balance')->default(0);
            $table->timestamps();
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->string('type', 16);
            $table->bigInteger('amount');
            $table->unsignedBigInteger('balance_after');
            $table->string('reference', 64);
            $table->string('idempotency_key', 96);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['wallet_id', 'idempotency_key']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('reference', 64)->unique();
            $table->string('gateway_reference', 96)->nullable()->unique();
            $table->unsignedBigInteger('amount');
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_webhooks', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key', 96)->unique();
            $table->string('type', 48);
            $table->string('payment_reference', 64)->nullable();
            $table->char('payload_hash', 64);
            $table->timestamp('received_at')->useCurrent();
        });

        $this->protectLedger();
    }

    public function down(): void
    {
        foreach (['payment_webhooks', 'payments', 'wallet_transactions', 'wallets'] as $table) {
            Schema::dropIfExists($table);
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS refuse_ledger_change()');
        }
    }

    /** The ledger only grows. The database enforces it, so a stray query or an admin tool cannot edit history. */
    private function protectLedger(): void
    {
        $message = 'wallet_transactions is append-only';

        match (DB::getDriverName()) {
            'sqlite' => array_map(fn (string $action) => DB::unprepared(
                "CREATE TRIGGER ledger_no_{$action} BEFORE {$action} ON wallet_transactions BEGIN SELECT RAISE(ABORT, '{$message}'); END"
            ), ['update', 'delete']),
            'mysql', 'mariadb' => array_map(fn (string $action) => DB::unprepared(
                "CREATE TRIGGER ledger_no_{$action} BEFORE {$action} ON wallet_transactions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'"
            ), ['update', 'delete']),
            'pgsql' => DB::unprepared(<<<SQL
                CREATE FUNCTION refuse_ledger_change() RETURNS trigger AS \$\$ BEGIN RAISE EXCEPTION '{$message}'; END \$\$ LANGUAGE plpgsql;
                CREATE TRIGGER ledger_no_change BEFORE UPDATE OR DELETE ON wallet_transactions FOR EACH ROW EXECUTE FUNCTION refuse_ledger_change();
                SQL),
            default => null,
        };
    }
};
