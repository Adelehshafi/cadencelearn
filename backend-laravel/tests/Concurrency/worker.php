<?php

/**
 * One request in a real operating-system process with its own database connection.
 * Usage: php worker.php <mode> <go-file> <ready-file> <number>
 */

use App\Exceptions\ApiException;
use App\Models\Course;
use App\Models\InstructorAvailability;
use App\Models\Payment;
use App\Models\User;
use App\Services\BookingService;
use App\Services\PaymentSettlementService;
use Illuminate\Contracts\Console\Kernel;
use Tests\Concurrency\NaiveBooking;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $mode, $go, $ready, $number] = $argv;
$students = User::query()->where('role', 'student')->orderBy('id')->get();
$slots = InstructorAvailability::query()->orderBy('id')->get();
$course = Course::query()->firstOrFail();

// Wait at the line until every worker has booted, then all start together.
touch($ready);
for ($deadline = microtime(true) + 40; ! file_exists($go); usleep(500)) {
    if (microtime(true) > $deadline) {
        exit('timeout');
    }
    clearstatcache(true, $go);
}

$book = fn (User $student, InstructorAvailability $slot, string $key) => app(BookingService::class)->book($student, $slot, $course, $course->session_price, $key)->code;

try {
    echo match ($mode) {
        'naive' => NaiveBooking::book($students[$number], $slots[0], $course) ? 'done' : 'refused',
        'slot' => $book($students[$number], $slots[0], "worker-key-000000{$number}") ? 'done' : '',
        'wallet' => $book($students[0], $slots[$number], "worker-key-000000{$number}") ? 'done' : '',
        'retry' => $book($students[0], $slots[0], 'the-same-key-for-all'),
        'payment' => app(PaymentSettlementService::class)->settle(Payment::query()->firstOrFail()) ? 'done' : 'refused',
        default => 'unknown mode',
    };
} catch (ApiException $e) {
    echo $e->errorCode;
}
