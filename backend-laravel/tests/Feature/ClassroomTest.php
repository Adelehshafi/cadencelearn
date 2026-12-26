<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use App\Services\BigBlueButtonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ClassroomTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cadence.bbb.base_url' => 'https://live.example.com/bigbluebutton', 'cadence.bbb.secret' => 'bbb-secret']);
        $this->travelTo('2027-01-05 08:00:00');
        $this->student = $this->student();
        $this->booking = $this->booking($this->student);
        $this->travelTo('2027-01-10 09:55:00');
    }

    private function join(User $user): TestResponse
    {
        return $this->actingAs($user)->postJson("/api/v1/bookings/{$this->booking->code}/join");
    }

    /** @param array<string, string> $header */
    private function recordingCallback(string $secret = 'bbb-secret', ?string $meeting = null, array $header = ['typ' => 'JWT', 'alg' => 'HS256']): TestResponse
    {
        $encode = fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $body = $encode(json_encode($header, JSON_THROW_ON_ERROR)).'.'.$encode(json_encode([
            'meeting_id' => $meeting ?? $this->booking->classroom()->firstOrFail()->meeting_id, 'record_id' => 'rec-1',
        ], JSON_THROW_ON_ERROR));

        return $this->post('/api/v1/webhooks/recording-ready', ['signed_parameters' => $body.'.'.$encode(hash_hmac('sha256', $body, $secret, true))]);
    }

    public function test_the_checksum_is_the_call_name_query_and_secret(): void
    {
        $url = app(BigBlueButtonService::class)->signedUrl('join', ['fullName' => 'سارا احمدی', 'meetingID' => 'a b']);
        $query = 'fullName='.rawurlencode('سارا احمدی').'&meetingID=a%20b';

        $this->assertSame("https://live.example.com/bigbluebutton/api/join?{$query}&checksum=".hash('sha256', "join{$query}bbb-secret"), $url);
    }

    public function test_the_role_in_the_join_link_comes_from_our_permissions(): void
    {
        Http::fake(['*/api/create*' => Http::response('<response><returncode>SUCCESS</returncode></response>')]);

        $this->assertStringContainsString('role=viewer', $this->join($this->student)->assertOk()->json('data.url'));
        $this->assertStringContainsString('role=moderator', $this->join($this->booking->instructor()->firstOrFail())->assertOk()->json('data.url'));
        $this->join($this->student())->assertForbidden();
    }

    public function test_the_room_opens_ten_minutes_early_and_closes_at_the_end(): void
    {
        Http::fake(['*' => Http::response('<response><returncode>SUCCESS</returncode></response>')]);

        $this->travelTo('2027-01-10 09:49:00');
        $this->join($this->student)->assertConflict()->assertJsonPath('opens_at', '2027-01-10T09:50:00Z');
        $this->travelTo('2027-01-10 11:01:00');
        $this->join($this->student)->assertConflict();
    }

    public function test_a_busy_or_silent_node_gives_503_with_retry_after(): void
    {
        Http::fakeSequence()->push('busy', 503)->push('<response><returncode>FAILED</returncode></response>');
        $this->join($this->student)->assertServiceUnavailable()->assertHeader('Retry-After', '30');
        $this->join($this->student)->assertServiceUnavailable();
    }

    public function test_a_node_that_does_not_answer_gives_503(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));
        $this->join($this->student)->assertServiceUnavailable()->assertJsonPath('code', 'CLASSROOM_UNAVAILABLE');
    }

    public function test_the_recording_callback_notifies_once_however_often_it_arrives(): void
    {
        $this->recordingCallback()->assertNoContent();
        $this->recordingCallback()->assertNoContent();

        $this->assertDatabaseHas('classroom_sessions', ['record_id' => 'rec-1']);
        $this->assertSame(1, $this->booking->notifications()->where('template', 'recording.ready')->count());
    }

    public function test_forged_recording_callbacks_are_refused(): void
    {
        $this->recordingCallback(secret: 'wrong')->assertUnauthorized();
        $this->recordingCallback(header: ['alg' => 'none'])->assertUnauthorized();
        $this->post('/api/v1/webhooks/recording-ready', ['signed_parameters' => 'x'])->assertUnauthorized();
        $this->recordingCallback(meeting: 'unknown')->assertGone();
    }

    public function test_the_recording_opens_only_for_its_own_people(): void
    {
        $this->recordingCallback();
        Http::fake(['*/api/getRecordings*' => Http::response('<response><returncode>SUCCESS</returncode><recordings><recording><playback><format><url>https://live.example.com/playback/rec-1</url></format></playback></recording></recordings></response>')]);

        $path = "/api/v1/bookings/{$this->booking->code}/recording";
        $this->actingAs($this->student)->getJson($path)->assertOk()->assertJsonPath('data.url', 'https://live.example.com/playback/rec-1');
        $this->actingAs($this->student())->getJson($path)->assertForbidden();
    }
}
