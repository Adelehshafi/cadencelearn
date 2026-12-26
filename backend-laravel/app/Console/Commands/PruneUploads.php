<?php

namespace App\Console\Commands;

use App\Models\CourseFile;
use App\Services\CourseMediaService;
use Illuminate\Console\Command;

class PruneUploads extends Command
{
    protected $signature = 'uploads:prune';

    protected $description = 'Delete uploads that were started more than a day ago and never finished';

    public function handle(CourseMediaService $media): int
    {
        CourseFile::query()->whereNull('ready_at')->where('created_at', '<', now()->subDay())->eachById($media->discard(...), 100);

        return self::SUCCESS;
    }
}
