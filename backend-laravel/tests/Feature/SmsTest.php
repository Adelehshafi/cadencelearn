<?php

namespace Tests\Feature;

use App\Contracts\SmsGateway;
use App\Enums\NotificationStatus;
use App\Enums\Role;
use App\Exceptions\SmsGatewayException;
use App\Jobs\SendSessionReminderJob;
use App\Models\Booking;
use App\Models\NotificationJob;
use App\Services\PatternSmsService;
use App\Services\Sms\KavenegarGateway;
use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SmsTest extends TestCase
{
    use RefreshDatabase;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-05 08:00:00');
        $this->booking = $this->booking();
    }

    private function message(string $template = 'session.reminder.1h'): NotificationJob
    {
        return NotificationJob::query()->where('template', $template)->firstOrFail();
    }

    /** Run one attempt the way a worker would, with a gateway that answers as told. */
    private function attempt(NotificationJob $message, ?SmsGatewayException $failure = null): SendSessionReminderJob
    {
        $gateway = $this->mock(SmsGateway::class);
        $failure ? $gateway->allows('sendPattern')->andThrow($failure) : $gateway->allows('sendPattern')->andReturn('m-1');

        if ($message->status === NotificationStatus::Queued) {
            $message->update(['status' => NotificationStatus::Sending]);
        }

        $job = (new SendSessionReminderJob($message->id))->withFakeQueueInteractions();
        $job->handle(app(PatternSmsService::class));

        return $job;
    }

    public function test_only_due_messages_are_queued_and_only_once(): void
    {
        Queue::fake();

        $this->artisan('notifications:dispatch-due');
        $this->artisan('notifications:dispatch-due');
        Queue::assertPushedOn('sms', SendSessionReminderJob::class);
        Queue::assertPushed(SendSessionReminderJob::class, 1);

        $this->travelTo('2027-01-10 09:00:30');
        $this->artisan('notifications:dispatch-due');
        Queue::assertPushed(SendSessionReminderJob::class, 3);
    }

    public function test_a_busy_gateway_is_retried_when_it_asks(): void
    {
        $job = $this->attempt($this->message(), SmsGatewayException::temporary('gateway busy (429)', 45));

        $job->assertReleased(45);
        $this->assertDatabaseHas('notification_jobs', ['id' => $this->message()->id, 'status' => 'retrying', 'attempts' => 1]);
        $this->assertSame([30, 120, 600, 1800], $job->backoff());

        $this->attempt($this->message());
        $this->assertDatabaseHas('notification_jobs', ['id' => $this->message()->id, 'status' => 'sent', 'attempts' => 2, 'provider_message_id' => 'm-1']);
    }

    public function test_a_permanent_error_stops_at_once_and_an_admin_can_send_again(): void
    {
        $message = $this->message();
        $job = $this->attempt($message, SmsGatewayException::permanent('gateway refused (424)'));
        $job->assertFailed();
        $job->failed(SmsGatewayException::permanent('gateway refused (424)'));
        $this->assertDatabaseHas('notification_jobs', ['id' => $message->id, 'status' => 'failed', 'last_error' => 'gateway refused (424)']);

        $this->actingAs($this->student())->postJson("/api/v1/notifications/{$message->id}/retry")->assertForbidden();
        $this->actingAs($this->person(Role::Admin))->postJson("/api/v1/notifications/{$message->id}/retry")->assertAccepted();
        $this->postJson("/api/v1/notifications/{$message->id}/retry")->assertConflict();
    }

    public function test_a_reminder_is_not_sent_after_the_class_has_started_or_was_cancelled(): void
    {
        $this->travelTo('2027-01-10 10:05:00');
        $this->attempt($this->message());
        $this->assertDatabaseHas('notification_jobs', ['template' => 'session.reminder.1h', 'status' => 'cancelled', 'attempts' => 0]);

        $this->attempt(tap($this->message('session.reminder.24h'))->update(['status' => NotificationStatus::Cancelled]));
        $this->assertDatabaseHas('notification_jobs', ['template' => 'session.reminder.24h', 'status' => 'cancelled', 'attempts' => 0]);
    }

    public function test_kavenegar_gets_the_pattern_and_never_leaks_its_key(): void
    {
        Http::fakeSequence()
            ->push(['return' => ['status' => 200], 'entries' => [['messageid' => 8792343]]])
            ->push(['return' => ['status' => 409]], 409)
            ->push(['return' => ['status' => 424]], 424);
        $gateway = new KavenegarGateway('SECRET-KEY');

        $this->assertSame('8792343', $gateway->sendPattern('09120000000', 'cl-reminder-1h', ['token' => '1405/10/20']));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/verify/lookup.json') && $request['template'] === 'cl-reminder-1h' && $request['token'] === '1405/10/20');

        foreach ([true, false] as $temporary) {
            try {
                $gateway->sendPattern('09120000000', 'x', []);
                $this->fail('An error was treated as sent.');
            } catch (SmsGatewayException $e) {
                $this->assertSame($temporary, $e->temporary);
            }
        }

        Http::swap(new Factory);
        Http::fake(fn () => throw new ConnectionException('could not reach https://api.kavenegar.com/v1/SECRET-KEY/'));

        try {
            $gateway->sendPattern('09120000000', 'x', []);
            $this->fail('An error was treated as sent.');
        } catch (SmsGatewayException $e) {
            $this->assertStringNotContainsString('SECRET-KEY', (string) $e);
        }
    }

    public function test_tokens_follow_the_providers_space_rules(): void
    {
        $message = $this->message();
        $message->update(['status' => NotificationStatus::Sending, 'tokens' => ['token' => 'two words', 'token10' => 'a b c d e f g']]);
        $this->mock(SmsGateway::class)->expects('sendPattern')
            ->with('09120000000', 'cl-reminder-1h', ['token' => "two\u{200C}words", 'token10' => "a b c d e f\u{200C}g"])->andReturn('m');

        app(PatternSmsService::class)->send($message->refresh());
    }

    public function test_message_dates_are_jalali_in_tehran_time(): void
    {
        $this->assertSame(['1405/10/20', '13:30'], [$this->message()->tokens['token'], $this->message()->tokens['token2']]);
        // Known dates: two new years, a leap day and the day after it.
        $this->assertSame(['1405/01/01', '1403/12/30', '1404/01/01', '1405/10/05'], array_map(
            fn (string $day): string => Jalali::format(CarbonImmutable::parse($day)), ['2026-03-21', '2025-03-20', '2025-03-21', '2026-12-26'],
        ));
    }
}
