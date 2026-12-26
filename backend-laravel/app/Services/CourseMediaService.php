<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Course;
use App\Models\CourseFile;
use App\Models\User;
use finfo;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Files arrive in numbered pieces, so a dropped connection costs one piece and not the whole
 * video. Nothing is ever written under public/, and stored names never come from the user.
 */
class CourseMediaService
{
    public function begin(Course $course, User $uploader, string $name, int $size): CourseFile
    {
        $name = trim(basename(str_replace('\\', '/', $name)));
        $extension = $this->allowedExtension($name);

        if ($size < 1 || $size > config()->integer('cadence.media.max_bytes')) {
            throw $this->rejected('FILE_TOO_LARGE', __('The file is empty or larger than the limit.'));
        }

        return CourseFile::create([
            'uuid' => (string) Str::uuid(),
            'course_id' => $course->id,
            'uploader_id' => $uploader->id,
            'name' => $name,
            'extension' => $extension,
            'size' => $size,
            'chunk_count' => (int) ceil($size / config()->integer('cadence.media.chunk_bytes')),
        ]);
    }

    /** @return list<int> the pieces received so far, which is all a paused upload needs to continue */
    public function storeChunk(CourseFile $file, int $index, UploadedFile $chunk): array
    {
        if ($file->ready_at !== null || $index < 0 || $index >= $file->chunk_count || $chunk->getSize() > config()->integer('cadence.media.chunk_bytes')) {
            throw $this->rejected('CHUNK_INVALID', __('This part does not belong to the upload.'));
        }

        $this->staging()->putFileAs($this->folder($file), $chunk, (string) $index);

        return $this->received($file);
    }

    /** @return list<int> */
    public function received(CourseFile $file): array
    {
        $indexes = array_map(fn (string $path): int => (int) basename($path), $this->staging()->files($this->folder($file)));
        sort($indexes);

        return $indexes;
    }

    public function complete(CourseFile $file): CourseFile
    {
        // Two "finish" clicks must not assemble the same file at once.
        $done = Cache::lock("upload:{$file->uuid}", 300)->get(fn (): CourseFile => $this->assemble($file->refresh()));

        return $done instanceof CourseFile ? $done : throw new ApiException('UPLOAD_BUSY', __('This upload is already being finished.'), 409);
    }

    /** The link works for five minutes, for one person, and still passes the policy when it is opened. */
    public function temporaryUrl(CourseFile $file, User $user): string
    {
        return URL::temporarySignedRoute('files.download', now()->addMinutes(config()->integer('cadence.media.link_minutes')), ['file' => $file->uuid, 'for' => $user->id]);
    }

    public function discard(CourseFile $file): void
    {
        $this->staging()->deleteDirectory($this->folder($file));

        if ($file->path) {
            $this->disk()->delete($file->path);
        }

        $file->delete();
    }

    public function disk(): Filesystem
    {
        return Storage::disk(config()->string('cadence.media.disk'));
    }

    private function assemble(CourseFile $file): CourseFile
    {
        if ($file->ready_at !== null) {
            return $file;
        }

        if (count($this->received($file)) !== $file->chunk_count) {
            throw new ApiException('UPLOAD_INCOMPLETE', __('Some parts have not arrived yet.'), 409, ['received' => $this->received($file)]);
        }

        $temporary = tmpfile() ?: throw new RuntimeException('No temporary file.');

        for ($index = 0; $index < $file->chunk_count; $index++) {
            $part = $this->staging()->readStream($this->folder($file)."/{$index}") ?? throw new RuntimeException('A part disappeared.');
            stream_copy_to_stream($part, $temporary);
            fclose($part);
        }

        $local = stream_get_meta_data($temporary)['uri'] ?? '';
        clearstatcache(true, $local);

        /** @var array<string, list<string>> $allowed */
        $allowed = config()->array('cadence.media.allowed');
        // The name and the browser's Content-Type are claims. The first bytes of the file are evidence.
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($local) ?: 'unknown';

        if (filesize($local) !== $file->size || ! in_array($mime, $allowed[$file->extension], true)) {
            $this->discard($file);

            throw $this->rejected('CONTENT_MISMATCH', __('The content of this file does not match its type.'));
        }

        $path = "courses/{$file->course_id}/{$file->uuid}.{$file->extension}";
        rewind($temporary);
        $this->disk()->writeStream($path, $temporary) || throw new RuntimeException('The file could not be stored.');
        $file->update(['path' => $path, 'mime' => $mime, 'sha256' => hash_file('sha256', $local), 'ready_at' => now()]);
        $this->staging()->deleteDirectory($this->folder($file));

        return $file;
    }

    private function allowedExtension(string $name): string
    {
        $parts = explode('.', mb_strtolower($name));
        $extension = end($parts);

        if (count($parts) < 2 || mb_strlen($name) > 200 || preg_match('/[\x00-\x1F]/', $name)
            || ! array_key_exists($extension, config()->array('cadence.media.allowed'))
            || array_intersect(array_slice($parts, 1), config()->array('cadence.media.blocked'))) {
            throw $this->rejected('FILE_TYPE_NOT_ALLOWED', __('This type of file is not allowed.'));
        }

        return $extension;
    }

    private function rejected(string $code, string $message): ApiException
    {
        return new ApiException($code, $message, 422);
    }

    /** Pieces stay on the app server's private disk even when finished files go to object storage. */
    private function staging(): Filesystem
    {
        return Storage::disk('local');
    }

    private function folder(CourseFile $file): string
    {
        return "uploads/{$file->uuid}";
    }
}
