<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientFundsException;
use App\Models\Payment;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use LogicException;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cadence.payment.webhook_secret' => 'test-secret']);
        $this->student = $this->student(balance: 100_000);
    }

    /** @param array<string, mixed> $overrides */
    private function webhook(array $overrides = [], ?string $signature = null, int $age = 0): TestResponse
    {
        $body = json_encode(['id' => 'evt_1', 'type' => 'payment.succeeded', 'reference' => 'PAY-1', 'amount' => 500_000, ...$overrides], JSON_THROW_ON_ERROR);
        $time = (string) (now()->getTimestamp() - $age);

        return $this->call('POST', '/api/v1/webhooks/payments', server: $this->transformHeadersToServerVars([
            'Content-Type' => 'application/json', 'Accept' => 'application/json', 'X-Timestamp' => $time,
            'X-Signature' => $signature ?? hash_hmac('sha256', "{$time}.{$body}", 'test-secret'),
        ]), content: $body);
    }

    private function payment(string $reference = 'PAY-1'): Payment
    {
        return Payment::create(['user_id' => $this->student->id, 'reference' => $reference, 'amount' => 500_000, 'gateway_reference' => "A-{$reference}"]);
    }

    public function test_a_replayed_webhook_credits_once(): void
    {
        $this->payment();

        $this->webhook()->assertOk()->assertExactJson(['status' => 'processed']);
        $this->webhook()->assertOk()->assertExactJson(['status' => 'duplicate_ignored']);
        // The same payment under a new event id is still one payment.
        $this->webhook(['id' => 'evt_2'])->assertOk()->assertExactJson(['status' => 'duplicate_ignored']);

        $this->assertSame(600_000, $this->balance($this->student));
    }

    public function test_forged_old_and_unsigned_webhooks_are_refused(): void
    {
        $this->payment();

        $this->webhook(signature: str_repeat('0', 64))->assertUnauthorized();
        $this->webhook(age: 301)->assertUnauthorized();
        config(['cadence.payment.webhook_secret' => '']);
        $this->webhook()->assertUnauthorized();

        $this->assertSame(100_000, $this->balance($this->student));
        $this->assertDatabaseCount('payment_webhooks', 0);
    }

    public function test_a_wrong_amount_changes_nothing_and_the_right_retry_still_works(): void
    {
        $this->payment();

        $this->webhook(['amount' => 1])->assertUnprocessable()->assertJsonPath('code', 'AMOUNT_MISMATCH');
        $this->webhook()->assertOk()->assertExactJson(['status' => 'processed']);
    }

    public function test_the_callback_address_alone_never_adds_money(): void
    {
        config(['cadence.payment.zarinpal.merchant_id' => 'test-merchant']);
        $this->payment();
        Http::fakeSequence('*/verify.json')->push(['data' => ['code' => -51]])->push(['data' => ['code' => 100]]);

        $this->getJson('/api/v1/payments/callback?Authority=A-PAY-1&Status=OK')->assertStatus(402);
        $this->assertSame(100_000, $this->balance($this->student));

        $this->getJson('/api/v1/payments/callback?Authority=A-PAY-1&Status=OK')->assertJsonPath('data.status', 'credited');
        // Refreshing the return page.
        $this->getJson('/api/v1/payments/callback?Authority=A-PAY-1&Status=OK')->assertJsonPath('data.status', 'already_credited');

        $this->assertSame(600_000, $this->balance($this->student));
        Http::assertSent(fn ($request) => $request['amount'] === 500_000 && $request['authority'] === 'A-PAY-1');
    }

    public function test_top_up_opens_the_gateway_page(): void
    {
        Http::fake(['*/request.json' => Http::response(['data' => ['code' => 100, 'authority' => 'A-77']])]);

        $this->actingAs($this->student)->postJson('/api/v1/wallet/top-ups', ['amount' => 500_000])->assertCreated()
            ->assertJsonPath('data.redirect_url', 'https://payment.zarinpal.com/pg/StartPay/A-77');
        $this->postJson('/api/v1/wallet/top-ups', ['amount' => 1])->assertUnprocessable();
        $this->assertSame(100_000, $this->balance($this->student));
    }

    public function test_overdraft_is_refused_and_the_ledger_stays_right(): void
    {
        $wallets = app(WalletService::class);
        $wallet = $wallets->walletOf($this->student);

        try {
            $wallets->debit($wallet, 100_001, 'booking', 'X', 'x');
            $this->fail('The overdraft was accepted.');
        } catch (InsufficientFundsException $e) {
            $this->assertSame(1, $e->context['shortfall']);
        }

        $wallets->debit($wallet, 100_000, 'booking', 'Y', 'y');
        $this->assertSame(0, $this->balance($this->student));
        $this->assertTrue($wallets->isConsistent($wallet));
        $this->artisan('wallets:audit')->assertSuccessful();
    }

    public function test_the_audit_finds_a_balance_edited_by_hand(): void
    {
        DB::table('wallets')->update(['balance' => 999_999]);

        $this->artisan('wallets:audit')->assertFailed();
    }

    public function test_ledger_rows_cannot_be_changed_by_code_or_by_sql(): void
    {
        $row = WalletTransaction::query()->firstOrFail();

        try {
            $row->update(['amount' => 1]);
            $this->fail('The model accepted a change.');
        } catch (LogicException) {
        }

        foreach ([fn () => DB::table('wallet_transactions')->update(['amount' => 1]), fn () => DB::table('wallet_transactions')->delete()] as $attack) {
            try {
                $attack();
                $this->fail('The database accepted a change.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }
    }
}
