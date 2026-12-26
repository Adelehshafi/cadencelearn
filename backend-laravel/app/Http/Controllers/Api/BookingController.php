<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookSessionRequest;
use App\Http\Requests\RescheduleRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Course;
use App\Models\InstructorAvailability;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class BookingController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $this->user($request);

        return BookingResource::collection(
            Booking::query()
                // Loaded up front: three queries for the page instead of three for every row.
                ->with(['course', 'student', 'instructor'])
                ->when($user->hasRole(Role::Student), fn ($query) => $query->where('student_id', $user->id))
                ->when($user->hasRole(Role::Instructor), fn ($query) => $query->where('instructor_id', $user->id))
                ->orderByDesc('starts_at')
                ->paginate(20)
        );
    }

    public function show(Booking $booking): BookingResource
    {
        Gate::authorize('view', $booking);

        return new BookingResource($booking->load(['course', 'student', 'instructor']));
    }

    public function store(BookSessionRequest $request): JsonResponse
    {
        $booking = $this->bookings->book(
            $this->user($request),
            InstructorAvailability::query()->findOrFail($request->integer('slot_id')),
            Course::query()->findOrFail($request->integer('course_id')),
            $request->integer('expected_price'),
            $request->string('idempotency_key')->toString(),
        );

        // 201 for a new booking, 200 when a retry gets the same one back.
        return (new BookingResource($booking->load(['course', 'instructor'])))->response()->setStatusCode($booking->wasRecentlyCreated ? 201 : 200);
    }

    public function reschedule(RescheduleRequest $request, Booking $booking): BookingResource
    {
        return new BookingResource($this->bookings->reschedule(
            $this->user($request),
            $booking,
            InstructorAvailability::query()->findOrFail($request->integer('slot_id')),
        ));
    }

    public function destroy(Request $request, Booking $booking): BookingResource
    {
        Gate::authorize('update', $booking);

        return new BookingResource($this->bookings->cancel($this->user($request), $booking));
    }
}
