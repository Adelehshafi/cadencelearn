<?php

namespace App\Http\Controllers\Api;

use App\Enums\NotificationStatus;
use App\Enums\Role;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\NotificationJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);

        return response()->json(
            NotificationJob::query()
                ->when(! $user->hasRole(Role::Admin), fn ($query) => $query->where('user_id', $user->id))
                ->latest('id')
                ->paginate(50, ['id', 'template', 'status', 'send_at', 'attempts', 'last_error'])
        );
    }

    public function retry(Request $request, NotificationJob $notification): JsonResponse
    {
        abort_unless($this->user($request)->hasRole(Role::Admin), 403);

        // Only a failed message can be sent again, and only by one click.
        $queued = NotificationJob::query()->whereKey($notification->id)->where('status', NotificationStatus::Failed)
            ->update(['status' => NotificationStatus::Queued, 'send_at' => now(), 'attempts' => 0, 'last_error' => null]);

        if ($queued === 0) {
            throw new ApiException('NOT_FAILED', __('Only failed messages can be sent again.'), 409);
        }

        return response()->json(['status' => 'queued'], 202);
    }
}
