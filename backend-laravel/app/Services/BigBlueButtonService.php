<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\ClassroomSession;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;

/**
 * Talks to a self-hosted BigBlueButton 3 node. The node stays separate from this app:
 * its own documentation asks for a clean, dedicated server with 8 cores and 16 GB.
 */
class BigBlueButtonService
{
    public function __construct(private readonly ReminderScheduler $reminders) {}

    /** @param array<string, scalar> $params */
    public function signedUrl(string $call, array $params): string
    {
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $checksum = hash('sha256', $call.$query.$this->secret());

        return rtrim(config()->string('cadence.bbb.base_url'), '/')."/api/{$call}?{$query}&checksum={$checksum}";
    }

    /** Safe to repeat: BigBlueButton returns the running meeting when the same one is created again. */
    public function create(ClassroomSession $session): void
    {
        $booking = $session->booking()->with('course')->firstOrFail();

        $this->call('create', [
            'meetingID' => $session->meeting_id,
            'name' => $booking->course->title,
            'record' => 'true',
            'autoStartRecording' => 'false',
            'allowStartStopRecording' => 'true',
            'meta_bbb-recording-ready-url' => route('webhooks.recording-ready'),
        ]);
    }

    /** The role comes from our own permissions. BigBlueButton 3 takes it as `role`, so no shared passwords are needed. */
    public function joinUrl(ClassroomSession $session, User $user, bool $moderator): string
    {
        return $this->signedUrl('join', [
            'fullName' => $user->name,
            'meetingID' => $session->meeting_id,
            'role' => $moderator ? 'moderator' : 'viewer',
            'userID' => (string) $user->id,
        ]);
    }

    public function recordingUrl(ClassroomSession $session): string
    {
        $url = (string) ($this->call('getRecordings', ['recordID' => (string) $session->record_id])->recordings->recording->playback->format->url ?? '');

        return $url !== '' ? $url : throw new ApiException('RECORDING_NOT_READY', __('The recording is not ready yet.'), 409);
    }

    /** BigBlueButton posts a JWT signed with the shared secret. 401 and 410 are the answers its documentation defines. */
    public function recordingReady(string $jwt): void
    {
        $claims = $this->verifiedClaims($jwt);
        $session = ClassroomSession::query()->where('meeting_id', $claims['meeting_id'] ?? '')->first()
            ?? throw new ApiException('MEETING_GONE', __('This meeting does not exist here.'), 410);

        DB::transaction(function () use ($session, $claims): void {
            // Only the first delivery finds an empty record id, so only the first one sends a message.
            $first = ClassroomSession::query()->whereKey($session->id)->whereNull('record_id')
                ->update(['record_id' => (string) ($claims['record_id'] ?? ''), 'recorded_at' => now()]);

            if ($first === 1) {
                $this->reminders->recordingReady($session->booking()->firstOrFail());
            }
        });
    }

    /** @return array<string, mixed> */
    private function verifiedClaims(string $jwt): array
    {
        $parts = explode('.', $jwt);
        $decode = fn (string $part): string => (string) base64_decode(strtr($part, '-_', '+/'), true);
        $valid = count($parts) === 3
            // Accepting whatever algorithm the token names is how "alg: none" forgeries work.
            && (json_decode($decode($parts[0]), true)['alg'] ?? null) === 'HS256'
            && hash_equals(hash_hmac('sha256', "{$parts[0]}.{$parts[1]}", $this->secret(), true), $decode($parts[2]));
        $claims = $valid ? json_decode($decode($parts[1]), true) : null;

        return is_array($claims) ? $claims : throw new ApiException('SIGNATURE_INVALID', __('The signature is not valid.'), 401);
    }

    /** @param array<string, scalar> $params */
    private function call(string $call, array $params): SimpleXMLElement
    {
        try {
            $response = Http::timeout(config()->integer('cadence.bbb.timeout_seconds'))->get($this->signedUrl($call, $params));
        } catch (ConnectionException) {
            throw $this->unavailable();
        }

        $xml = $response->successful() ? @simplexml_load_string($response->body(), options: LIBXML_NONET) : false;

        return $xml !== false && (string) $xml->returncode === 'SUCCESS' ? $xml : throw $this->unavailable();
    }

    private function unavailable(): ApiException
    {
        return new ApiException('CLASSROOM_UNAVAILABLE', __('The classroom server is busy. Your place is safe; please try again in a moment.'), 503, ['retry_after' => 30], ['Retry-After' => '30']);
    }

    private function secret(): string
    {
        $secret = config()->string('cadence.bbb.secret');

        return $secret !== '' ? $secret : throw new ApiException('CLASSROOM_NOT_CONFIGURED', __('The classroom server is not set up yet.'), 503);
    }
}
