<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BeginUploadRequest;
use App\Http\Resources\CourseFileResource;
use App\Models\Course;
use App\Models\CourseFile;
use App\Services\CourseMediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CourseFileController extends Controller
{
    public function __construct(private readonly CourseMediaService $media) {}

    public function index(Course $course): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', [CourseFile::class, $course]);

        return CourseFileResource::collection($course->files()->whereNotNull('ready_at')->latest('id')->paginate(50));
    }

    /** One call per file, so many files upload side by side and one bad file does not stop the rest. */
    public function begin(BeginUploadRequest $request, Course $course): JsonResponse
    {
        $file = $this->media->begin($course, $this->user($request), $request->string('name')->toString(), $request->integer('size'));

        return (new CourseFileResource($file))->response()->setStatusCode(201);
    }

    public function chunk(Request $request, CourseFile $file, int $index): JsonResponse
    {
        Gate::authorize('update', $file);
        $request->validate(['chunk' => 'required|file']);

        return response()->json(['received' => $this->media->storeChunk($file, $index, $request->file('chunk'))]);
    }

    /** What has arrived so far. A paused or dropped upload asks this and sends only the rest. */
    public function progress(CourseFile $file): JsonResponse
    {
        Gate::authorize('update', $file);

        return response()->json(['received' => $this->media->received($file), 'chunk_count' => $file->chunk_count]);
    }

    public function complete(CourseFile $file): CourseFileResource
    {
        Gate::authorize('update', $file);

        return new CourseFileResource($this->media->complete($file));
    }

    public function link(Request $request, CourseFile $file): JsonResponse
    {
        Gate::authorize('view', $file);
        abort_if($file->ready_at === null, 404);

        return response()->json(['data' => [
            'url' => $this->media->temporaryUrl($file, $this->user($request)),
            'expires_in' => config()->integer('cadence.media.link_minutes') * 60,
        ]])->header('Cache-Control', 'no-store');
    }

    /** The `signed` middleware has checked the link. This checks the person: a forwarded link opens for nobody else. */
    public function download(Request $request, CourseFile $file): StreamedResponse
    {
        abort_unless($request->integer('for') === $this->user($request)->id, 403);
        Gate::authorize('view', $file);
        abort_if($file->path === null, 404);

        return response()->streamDownload(function () use ($file): void {
            $stream = $this->media->disk()->readStream((string) $file->path);

            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, $file->name, [
            'Content-Type' => (string) $file->mime,
            'Content-Length' => (string) $file->size,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroy(CourseFile $file): JsonResponse
    {
        Gate::authorize('delete', $file);
        $this->media->discard($file);

        return response()->json(null, 204);
    }
}
