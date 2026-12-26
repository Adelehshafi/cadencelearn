<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseFile;
use App\Models\Lesson;
use App\Services\AiTeachingAssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AssistantController extends Controller
{
    public function __construct(private readonly AiTeachingAssistantService $assistant) {}

    public function summary(Lesson $lesson): JsonResponse
    {
        $this->authorizeCourse($lesson->course()->firstOrFail());

        return response()->json(['data' => $this->assistant->summarize($lesson)]);
    }

    public function quiz(Lesson $lesson): JsonResponse
    {
        $this->authorizeCourse($lesson->course()->firstOrFail());

        return response()->json(['data' => $this->assistant->quiz($lesson)]);
    }

    public function ask(Request $request, Course $course): JsonResponse
    {
        $this->authorizeCourse($course);
        $question = $request->validate(['question' => 'required|string|min:3|max:500'])['question'];

        return response()->json(['data' => $this->assistant->ask($course, $question)]);
    }

    /** The assistant quotes lessons, so it follows the same rule as the course files. */
    private function authorizeCourse(Course $course): void
    {
        Gate::authorize('viewAny', [CourseFile::class, $course]);
    }
}
