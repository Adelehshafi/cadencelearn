<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Course;
use App\Models\InstructorAvailability;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Sample data only. Every person, course and price is made up. */
class DatabaseSeeder extends Seeder
{
    public function run(WalletService $wallets): void
    {
        $password = config('cadence.demo_password') ?: Str::password(16, symbols: false);
        $people = [];

        foreach (Role::cases() as $role) {
            $people[$role->value] = User::factory()->role($role)->create([
                'name' => 'Sample '.ucfirst($role->value),
                'email' => "{$role->value}@example.com",
                'password' => $password,
            ]);
        }

        $this->command->info("Sample users: admin@, instructor@ and student@example.com / {$password}");

        $course = Course::create(['instructor_id' => $people['instructor']->id, 'title' => 'IELTS Speaking', 'session_price' => 850_000]);
        $course->lessons()->create(['title' => 'Speaking, part 2', 'segments' => [
            ['at' => 45, 'term' => 'cue card', 'text' => 'The cue card gives you one topic and four points to cover.'],
            ['at' => 190, 'term' => 'one minute', 'text' => 'You have one minute to prepare, so write key words and not sentences.'],
            ['at' => 410, 'term' => 'linking words', 'text' => 'Use linking words to connect your points and keep speaking for two minutes.'],
            ['at' => 655, 'term' => 'past tense', 'text' => 'Most topics ask about an experience, so the past tense carries the story.'],
        ]]);

        foreach (range(1, 5) as $day) {
            foreach ([10, 14, 16] as $hour) {
                $start = now(config()->string('cadence.display_timezone'))->addDays($day)->setTime($hour, 0)->utc()->toImmutable();
                InstructorAvailability::create(['instructor_id' => $people['instructor']->id, 'starts_at' => $start, 'ends_at' => $start->addHour()]);
            }
        }

        $wallets->credit($wallets->walletOf($people['student']), 3_000_000, 'topup', 'SAMPLE', 'sample');
    }
}
