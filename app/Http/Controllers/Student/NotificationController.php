<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    use ApiResponse;

    /**
     * Get paginated notifications for the authenticated user (unread first).
     *
     * GET /api/notifications
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max($request->integer('per_page', 20), 1), 50);

        $notifications = Notification::where('user_id', $request->user()->id)
            ->orderByRaw('read_at IS NOT NULL')
            ->orderByDesc('created_at')
            ->paginate($perPage, ['id', 'user_id', 'title', 'body', 'type', 'data', 'read_at', 'created_at']);

        return $this->paginatedResponse($notifications);
    }

    /**
     * Mark a notification as read.
     *
     * POST /api/notifications/{id}/read
     */
    public function markRead(Request $request, int $id): JsonResponse
    {
        $notification = Notification::where('user_id', $request->user()->id)
            ->findOrFail($id);

        if (! $notification->read_at) {
            $notification->update(['read_at' => now()]);
        }

        return $this->successResponse($notification, 'Notification marked as read.');
    }
}
