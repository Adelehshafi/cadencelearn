<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Six real PHP processes act at the same moment. Runs on SQLite here and on MySQL in the GitHub checks. */
class ConcurrencyTest extends TestCase
{
    private const WORKERS = 6;

    private string $directory;

    /** @var array<string, string> */
    private array $environment = ['APP_ENV' => 'testing'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'cadence-'.Str::random(10);
        mkdir($this->directory);

        if (DB::getDriverName() === 'sqlite') {
            // A file, because an in-memory database is private to one process.
            $database = $this->directory.DIRECTORY_SEPARATOR.'race.sqlite';
            touch($database);
            config(['database.connections.sqlite.database' => $database]);
            DB::purge('sqlite');
            $this->environment += ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database];
        }

        $this->artisan('migrate:fresh')->assertSuccessful();
        $course = $this->course();

        for ($i = 0; $i < self::WORKERS; $i++) {
            // Different days, so only the wallet can say no when one student books them all.
            $this->slot($course, now()->addDays($i + 2)->format('Y-m-d 10:00:00'));
        }
    }

    protected function tearDown(): void
    {
        DB::getDriverName() === 'sqlite' ? DB::purge('sqlite') : $this->artisan('migrate:fresh');
        array_map('unlink', glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: []);
        @rmdir($this->directory);
        parent::tearDown();
    }

    public function test_the_naive_version_double_books(): void
    {
        $this->students(self::WORKERS);
        $this->race('naive');

        $this->assertGreaterThan(1, Booking::query()->count(), 'The unsafe code should reproduce the bug.');
    }

    public function test_six_students_one_slot_one_winner(): void
    {
        $this->students(self::WORKERS);

        $this->assertSame(['SLOT_TAKEN' => 5, 'done' => 1], $this->race('slot'));
        $this->assertSame(1, Booking::query()->count());
        $this->assertSame(self::WORKERS * 2_000_000 - self::PRICE, (int) DB::table('wallets')->sum('balance'), 'Only the winner pays.');
    }

    public function test_one_wallet_cannot_be_spent_twice(): void
    {
        [$student] = $this->students(1);

        // 2,000,000 pays for two sessions of 850,000, whichever two arrive first.
        $this->assertSame(['INSUFFICIENT_FUNDS' => 4, 'done' => 2], $this->race('wallet'));
        $this->assertSame(300_000, $this->balance($student));
        $this->assertTrue(app(WalletService::class)->isConsistent($student->wallet()->firstOrFail()));
    }

    public function test_six_copies_of_one_request_make_one_booking(): void
    {
        $this->students(1);

        $this->assertSame([6], array_values($this->race('retry')), 'Every copy should get the same booking code.');
        $this->assertSame(1, Booking::query()->count());
    }

    public function test_six_notices_of_one_payment_credit_it_once(): void
    {
        [$student] = $this->students(1);
        Payment::create(['user_id' => $student->id, 'reference' => 'PAY-1', 'amount' => 500_000]);

        $this->assertSame(['done' => 1, 'refused' => 5], $this->race('payment'));
        $this->assertSame(2_500_000, $this->balance($student));
    }

    /** @return list<User> */
    private function students(int $count): array
    {
        return array_map(fn (): User => $this->person(Role::Student, 2_000_000), range(1, $count));
    }

    /** @return array<string, int> */
    private function race(string $mode): array
    {
        $go = $this->directory.DIRECTORY_SEPARATOR.'go';
        $workers = [];

        for ($i = 0; $i < self::WORKERS; $i++) {
            $ready = $this->directory.DIRECTORY_SEPARATOR."ready-{$i}";
            $workers[$ready] = new Process([PHP_BINARY, base_path('tests/Concurrency/worker.php'), $mode, $go, $ready, (string) $i], base_path(), $this->environment);
            $workers[$ready]->start();
        }

        for ($deadline = microtime(true) + 40; count(array_filter(array_keys($workers), 'file_exists')) < self::WORKERS; usleep(5000)) {
            $this->assertLessThan($deadline, microtime(true), 'Workers did not start in time.');
        }

        touch($go);
        $results = [];

        foreach ($workers as $worker) {
            $worker->wait();
            $this->assertNotSame('', $worker->getOutput(), $worker->getErrorOutput());
            $results[] = trim($worker->getOutput());
        }

        $counts = array_count_values($results);
        ksort($counts);

        return $counts;
    }
}
