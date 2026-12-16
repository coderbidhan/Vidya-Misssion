<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CancelLiveClassRequest;
use App\Http\Requests\Admin\LiveClassRequest;
use App\Http\Requests\Admin\RescheduleLiveClassRequest;
use App\Http\Requests\Admin\UpdateLiveClassStatusRequest;
use App\Models\LiveClass;
use App\Models\Notification;
use App\Services\MeetingProviderService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LiveClassController extends Controller
{
    use ApiResponse;

    /**
     * Operational statistics for Live Class Dashboard.
     *
     * GET /api/admin/live-classes/dashboard-stats
     */
    public function dashboardStats(Request $request): JsonResponse
    {
        $now = now();

        $agg = LiveClass::selectRaw(
            'COUNT(*) as total_classes,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as scheduled_classes,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as live_classes,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed_classes,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled_classes,
            SUM(CASE WHEN status = ? AND scheduled_at >= ? THEN 1 ELSE 0 END) as upcoming_classes',
            ['scheduled', 'live', 'completed', 'cancelled', 'scheduled', $now]
        )->first();

        $requiringAttention = LiveClass::requiringAttention()->count();

        // Grade breakdown for Classes 1–10
        $gradeBreakdown = LiveClass::selectRaw('class_level, count(*) as count')
            ->whereNotNull('class_level')
            ->whereBetween('class_level', [1, 10])
            ->groupBy('class_level')
            ->pluck('count', 'class_level');

        $grades = [];
        for ($i = 1; $i <= 10; $i++) {
            $grades[$i] = (int) ($gradeBreakdown[$i] ?? 0);
        }

        // Platform breakdown
        $platformBreakdown = LiveClass::selectRaw('platform, count(*) as count')
            ->groupBy('platform')
            ->pluck('count', 'platform');

        return $this->successResponse([
            'total_classes' => (int) ($agg->total_classes ?? 0),
            'scheduled_classes' => (int) ($agg->scheduled_classes ?? 0),
            'live_classes' => (int) ($agg->live_classes ?? 0),
            'completed_classes' => (int) ($agg->completed_classes ?? 0),
            'cancelled_classes' => (int) ($agg->cancelled_classes ?? 0),
            'upcoming_classes' => (int) ($agg->upcoming_classes ?? 0),
            'requiring_attention' => $requiringAttention,
            'grade_breakdown' => $grades,
            'platform_breakdown' => $platformBreakdown,
        ], 'Live class dashboard metrics retrieved.');
    }

    /**
     * List live classes with searching, filtering, and pagination.
     *
     * GET /api/admin/live-classes
     */
    public function index(Request $request): JsonResponse
    {
        $query = LiveClass::with([
            'chapter:id,title,subject_id,class_level',
            'subject:id,name,color,icon',
            'teacher:id,name,email',
            'creator:id,name',
        ]);

        if ($request->filled('class_level')) {
            $classLevel = $request->integer('class_level');
            $query->where(function ($q) use ($classLevel) {
                $q->where('class_level', $classLevel)
                    ->orWhereHas('chapter', fn ($ch) => $ch->where('class_level', $classLevel));
            });
        }

        if ($request->filled('subject_id')) {
            $subjectId = $request->integer('subject_id');
            $query->where(function ($q) use ($subjectId) {
                $q->where('subject_id', $subjectId)
                    ->orWhereHas('chapter', fn ($ch) => $ch->where('subject_id', $subjectId));
            });
        }

        if ($request->filled('chapter_id')) {
            $query->where('chapter_id', $request->integer('chapter_id'));
        }

        if ($request->filled('teacher_id')) {
            $query->where('teacher_id', $request->integer('teacher_id'));
        }

        if ($request->filled('status')) {
            $status = $request->input('status');
            if ($status === 'attention') {
                $query->requiringAttention();
            } else {
                $query->where('status', $status);
            }
        }

        if ($request->filled('platform')) {
            $query->where('platform', $request->input('platform'));
        }

        if ($request->filled('is_published')) {
            $query->where('is_published', filter_var($request->input('is_published'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('scheduled_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('scheduled_at', '<=', $request->input('date_to'));
        }

        if ($request->filled('search')) {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $request->input('search'));
            $query->where(function ($q) use ($escaped) {
                $q->where('title', 'like', "%{$escaped}%")
                    ->orWhere('description', 'like', "%{$escaped}%")
                    ->orWhere('learning_objectives', 'like', "%{$escaped}%")
                    ->orWhere('meeting_url', 'like', "%{$escaped}%")
                    ->orWhereHas('teacher', fn ($t) => $t->where('name', 'like', "%{$escaped}%"));
            });
        }

        $perPage = min(max($request->integer('per_page', 20), 1), 100);

        $classes = $query->orderByDesc('scheduled_at')
            ->paginate($perPage);

        return $this->paginatedResponse($classes);
    }

    /**
     * Get details of a single live class.
     *
     * GET /api/admin/live-classes/{id}
     */
    public function show(int $id): JsonResponse
    {
        $class = LiveClass::with([
            'chapter.subject',
            'subject',
            'teacher:id,name,email,mobile',
            'creator:id,name',
            'updater:id,name',
        ])->findOrFail($id);

        return $this->successResponse($class);
    }

    /**
     * Create a new live class.
     *
     * POST /api/admin/live-classes
     */
    public function store(LiveClassRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['status'] = $data['status'] ?? 'scheduled';
        $data['is_published'] = array_key_exists('is_published', $data) ? (bool) $data['is_published'] : true;
        $data['created_by'] = $request->user()?->id;
        $data['updated_by'] = $request->user()?->id;

        $class = LiveClass::create($data);

        // Optionally send in-app notification to students
        if ($request->boolean('notify_students', true) && $class->is_published) {
            $this->notifyStudentsAboutClass($class, 'scheduled');
        }

        return $this->successResponse($class->fresh(['subject', 'chapter', 'teacher:id,name']), 'Live class scheduled successfully.', 201);
    }

    /**
     * Update an existing live class.
     *
     * PUT /api/admin/live-classes/{id}
     */
    public function update(LiveClassRequest $request, int $id): JsonResponse
    {
        $class = LiveClass::findOrFail($id);
        $data = $request->validated();
        $data['updated_by'] = $request->user()?->id;

        if (($data['status'] ?? $class->status) === 'scheduled') {
            $data['cancellation_reason'] = null;
        }

        $class->update($data);

        if ($request->boolean('notify_students', false) && $class->is_published) {
            $this->notifyStudentsAboutClass($class, 'updated');
        }

        return $this->successResponse($class->fresh(['subject', 'chapter', 'teacher:id,name']), 'Live class updated successfully.');
    }

    /**
     * Update only the meeting link (and optionally platform) of a live class.
     *
     * PATCH /api/admin/live-classes/{id}/meeting-link
     */
    public function updateMeetingLink(Request $request, int $id): JsonResponse
    {
        $class = LiveClass::findOrFail($id);

        $validated = $request->validate([
            'platform' => ['nullable', 'in:google_meet,zoom,teams,youtube_live,other'],
            'meeting_url' => ['required', 'url', 'max:1000'],
        ]);

        $platform = $validated['platform'] ?? $class->platform ?? 'other';
        $validation = MeetingProviderService::validateMeetingUrl($validated['meeting_url'], $platform);

        if (! $validation['valid']) {
            return $this->errorResponse(
                $validation['error'] ?? 'Invalid meeting URL.',
                422,
                'VALIDATION_ERROR',
                ['meeting_url' => [$validation['error'] ?? 'Invalid meeting URL.']]
            );
        }

        $class->update([
            'platform' => $platform,
            'meeting_url' => trim($validated['meeting_url']),
            'meeting_id' => MeetingProviderService::extractMeetingId($validated['meeting_url'], $platform),
            'updated_by' => $request->user()?->id,
        ]);

        return $this->successResponse($class->fresh(['subject', 'chapter', 'teacher:id,name']), 'Meeting URL updated successfully.');
    }

    /**
     * Update the status of a live class.
     *
     * PATCH /api/admin/live-classes/{id}/status
     */
    public function updateStatus(UpdateLiveClassStatusRequest $request, int $id): JsonResponse
    {
        $class = LiveClass::findOrFail($id);
        $previousStatus = $class->status;
        $newStatus = $request->status;

        $updateData = [
            'status' => $newStatus,
            'updated_by' => $request->user()?->id,
        ];

        if ($request->has('recording_url')) {
            $updateData['recording_url'] = $request->filled('recording_url') ? $request->recording_url : null;
        }

        if ($newStatus === 'cancelled') {
            $updateData['cancellation_reason'] = $request->filled('cancellation_reason')
                ? $request->cancellation_reason
                : ($class->cancellation_reason ?: 'Cancelled by administrator.');
        } elseif ($newStatus === 'scheduled') {
            $updateData['cancellation_reason'] = null;
        } elseif ($request->filled('cancellation_reason')) {
            $updateData['cancellation_reason'] = $request->cancellation_reason;
        }

        if ($request->has('is_published')) {
            $updateData['is_published'] = $request->boolean('is_published');
        }

        $class->update($updateData);

        // Notify students only on transition into 'live'
        if ($newStatus === 'live' && $previousStatus !== 'live' && $class->is_published) {
            $this->notifyStudentsAboutClass($class, 'live');
        }

        return $this->successResponse($class->fresh(['subject', 'chapter', 'teacher:id,name']), "Live class marked as {$newStatus}.");
    }

    /**
     * Reschedule a live class.
     *
     * PATCH /api/admin/live-classes/{id}/reschedule
     */
    public function reschedule(RescheduleLiveClassRequest $request, int $id): JsonResponse
    {
        $class = LiveClass::findOrFail($id);

        $updateData = [
            'scheduled_at' => $request->scheduled_at,
            'status' => 'scheduled',
            'cancellation_reason' => null,
            'updated_by' => $request->user()?->id,
        ];

        if ($request->filled('duration_minutes')) {
            $updateData['duration_minutes'] = $request->integer('duration_minutes');
        }

        $class->update($updateData);

        if ($request->boolean('notify_students', true) && $class->is_published) {
            $this->notifyStudentsAboutClass($class, 'rescheduled', $request->input('reschedule_reason'));
        }

        return $this->successResponse($class->fresh(['subject', 'chapter', 'teacher:id,name']), 'Live class rescheduled successfully.');
    }

    /**
     * Cancel a live class with reason.
     *
     * PATCH /api/admin/live-classes/{id}/cancel
     */
    public function cancel(CancelLiveClassRequest $request, int $id): JsonResponse
    {
        $class = LiveClass::findOrFail($id);

        if (! $class->canCancel() && $class->status !== 'cancelled') {
            return $this->errorResponse("Cannot cancel a live class that is currently '{$class->status}'.", 422);
        }

        $class->update([
            'status' => 'cancelled',
            'cancellation_reason' => $request->reason,
            'updated_by' => $request->user()?->id,
        ]);

        if ($request->boolean('notify_students', true) && $class->is_published) {
            $this->notifyStudentsAboutClass($class, 'cancelled');
        }

        return $this->successResponse($class->fresh(['subject', 'chapter', 'teacher:id,name']), 'Live class cancelled successfully.');
    }

    /**
     * Delete a live class.
     *
     * DELETE /api/admin/live-classes/{id}
     */
    public function destroy(int $id): JsonResponse
    {
        $class = LiveClass::findOrFail($id);
        $class->delete();

        return $this->successResponse(null, 'Live class deleted successfully.');
    }

    /**
     * Helper to send in-app notifications to eligible students.
     */
    private function notifyStudentsAboutClass(LiveClass $class, string $action, ?string $extraReason = null): void
    {
        $tz = $class->timezone ?: 'Asia/Kolkata';
        $formattedTime = $class->scheduled_at->copy()->timezone($tz)->format('d M Y, h:i A');

        $title = match ($action) {
            'scheduled' => "New Live Class: {$class->title}",
            'rescheduled' => "Rescheduled: {$class->title}",
            'cancelled' => "Cancelled: {$class->title}",
            'live' => "LIVE NOW: {$class->title}",
            default => "Update: {$class->title}",
        };

        $body = match ($action) {
            'scheduled' => "A new live class is scheduled for {$formattedTime} ({$tz}).",
            'rescheduled' => "This class has been moved to {$formattedTime} ({$tz})."
                .($extraReason ? " Reason: {$extraReason}" : ''),
            'cancelled' => 'Class cancelled. Reason: '.($class->cancellation_reason ?? 'Administrative rescheduling.'),
            'live' => 'The live session has started! Join now.',
            default => "Live class schedule updated ({$formattedTime} {$tz}).",
        };

        $students = LiveClass::activeStudentsQuery($class->class_level)->pluck('id');

        if ($students->isEmpty()) {
            return;
        }

        $now = now();
        $notifications = $students->map(fn ($studentId) => [
            'user_id' => $studentId,
            'title' => $title,
            'body' => $body,
            'type' => "live_class_{$action}",
            'data' => json_encode([
                'live_class_id' => $class->id,
                'class_level' => $class->class_level,
                'scheduled_at' => $class->scheduled_at->toIso8601String(),
                'platform' => $class->platform,
            ]),
            'read_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ])->toArray();

        collect($notifications)->chunk(500)->each(fn ($chunk) => Notification::insert($chunk->toArray()));
    }
}
