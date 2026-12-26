<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\OpenSlotRequest;
use App\Models\InstructorAvailability;
use App\Models\User;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AvailabilityController extends Controller
{
    /** One instructor's week. Says that a time is taken, never by whom. */
    public function index(Request $request, User $instructor): JsonResponse
    {
        $from = CarbonImmutable::parse($request->validate(['from' => 'required|date'])['from']);

        $slots = InstructorAvailability::query()
            ->where('instructor_id', $instructor->id)
            ->whereBetween('starts_at', [$from, $from->addWeek()])
            ->withExists('booking')
            ->orderBy('starts_at')
            ->get();

        return response()->json(['data' => $slots->map(fn (InstructorAvailability $slot): array => [
            'id' => $slot->id,
            'starts_at' => $slot->starts_at->toIso8601ZuluString(),
            'ends_at' => $slot->ends_at->toIso8601ZuluString(),
            'available' => ! $slot->getAttribute('booking_exists') && $slot->starts_at->isFuture(),
        ])]);
    }

    public function store(OpenSlotRequest $request, AvailabilityService $calendar): JsonResponse
    {
        $start = CarbonImmutable::parse($request->string('starts_at')->toString())->utc();
        $slot = $calendar->open($this->user($request), $start, $start->addMinutes($request->integer('minutes')));

        return response()->json(['data' => ['id' => $slot->id, 'starts_at' => $slot->starts_at->toIso8601ZuluString(), 'ends_at' => $slot->ends_at->toIso8601ZuluString()]], 201);
    }

    public function destroy(InstructorAvailability $slot, AvailabilityService $calendar): JsonResponse
    {
        Gate::authorize('delete', $slot);
        $calendar->close($slot);

        return response()->json(null, 204);
    }
}
