<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\BigBlueButtonService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ClassroomController extends Controller
{
    public function __construct(private readonly BigBlueButtonService $classroom) {}

    /** The join address is made for one person at the moment they enter, and is never stored or logged. */
    public function join(Request $request, Booking $booking): JsonResponse
    {
        Gate::authorize('view', $booking);

        $opens = $booking->starts_at->subMinutes(config()->integer('cadence.booking.join_early_minutes'));

        if ($booking->status !== BookingStatus::Confirmed || ! now()->between($opens, $booking->ends_at)) {
            throw new ApiException('CLASSROOM_CLOSED', __('The classroom is not open now.'), 409, ['opens_at' => $opens->toIso8601ZuluString()]);
        }

        $session = $booking->classroom()->firstOrFail();
        $this->classroom->create($session);

        return response()->json(['data' => [
            'url' => $this->classroom->joinUrl($session, $this->user($request), Gate::allows('moderate', $booking)),
        ]])->header('Cache-Control', 'no-store');
    }

    public function recording(Booking $booking): JsonResponse
    {
        Gate::authorize('view', $booking);
        $session = $booking->classroom()->firstOrFail();

        if ($session->record_id === null) {
            throw new ApiException('RECORDING_NOT_READY', __('The recording is not ready yet.'), 409);
        }

        return response()->json(['data' => ['url' => $this->classroom->recordingUrl($session)]])->header('Cache-Control', 'no-store');
    }

    public function recordingReady(Request $request): Response
    {
        $this->classroom->recordingReady($request->string('signed_parameters')->toString());

        return response()->noContent();
    }
}
