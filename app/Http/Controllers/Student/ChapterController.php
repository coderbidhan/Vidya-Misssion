<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Chapter;
use App\Models\Progress;
use App\Models\Subject;
use App\Services\ProgressService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChapterController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly ProgressService $progressService) {}

    /**
     * List chapters for a subject with progress status.
     *
     * GET /api/subjects/{id}/chapters
     */
    public function bySubject(Request $request, int $subjectId): JsonResponse
    {
        $subject = Subject::where('is_active', true)->findOrFail($subjectId, ['id', 'name', 'color', 'icon']);
        $user = $request->user();
        $hasAccess = $user ? $user->hasAccess() : false;

        // Determine this student's class level from their profile
        $studentClassRaw = $user?->studentProfile?->class;
        $studentClass = null;
        if ($studentClassRaw !== null && $studentClassRaw !== '') {
            $studentClass = is_numeric($studentClassRaw)
                ? (int) $studentClassRaw
                : (preg_match('/(\d+)/', (string) $studentClassRaw, $m) ? (int) $m[1] : null);
        }

        $chapterRows = $subject->chapters()
            ->where('is_active', true)
            ->when($studentClass, fn ($q) => $q->where(fn ($inner) => $inner->where('class_level', $studentClass)
                ->orWhereNull('class_level')
            ))
            ->orderBy('class_level')
            ->orderBy('sort_order')
            ->get(['id', 'title', 'class_level', 'sort_order']);

        $chapterIds = $chapterRows->pluck('id');
        $completedChapterIds = $chapterIds->isNotEmpty()
            ? Progress::where('user_id', $user->id)
                ->whereIn('chapter_id', $chapterIds)
                ->where('is_completed', true)
                ->pluck('chapter_id')
                ->flip()
            : collect();

        $chapters = $chapterRows->map(fn ($chapter) => [
            'id' => $chapter->id,
            'title' => $chapter->title,
            'class_level' => $chapter->class_level,
            'sort_order' => $chapter->sort_order,
            'is_completed' => $completedChapterIds->has($chapter->id),
            'is_locked' => ! $hasAccess,
        ]);

        return $this->successResponse([
            'subject' => $subject->only(['id', 'name', 'color', 'icon']),
            'chapters' => $chapters,
            'has_access' => $hasAccess,
        ]);
    }

    /**
     * Get a single chapter with its completion status.
     *
     * GET /api/chapters/{id}
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $chapter = Chapter::where('is_active', true)->with('subject')->findOrFail($id);
        $user = $request->user();
        $hasAccess = $user ? $user->hasAccess() : false;

        $isCompleted = Progress::where('user_id', $user->id)
            ->where('chapter_id', $id)
            ->where('is_completed', true)
            ->exists();

        return $this->successResponse([
            'chapter' => $chapter,
            'is_completed' => $isCompleted,
            'is_locked' => ! $hasAccess,
            'has_access' => $hasAccess,
        ]);
    }

    /**
     * Mark a chapter as completed and award a reward.
     *
     * POST /api/chapters/{id}/complete
     */
    public function complete(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        if (! $user || ! $user->hasAccess()) {
            return $this->errorResponse(
                'Trial expired. Please subscribe to continue learning and complete chapters.',
                403,
                'TRIAL_EXPIRED',
                [],
                ['subscription_required' => true]
            );
        }

        $chapter = Chapter::where('is_active', true)->findOrFail($id);

        $this->progressService->markChapterComplete($user, $chapter);
        $reward = $this->progressService->awardReward($user, $chapter, 'chapter_complete', [
            'chapter_title' => $chapter->title,
            'message' => 'Congratulations! Chapter completed!',
        ]);

        return $this->successResponse([
            'completed' => true,
            'reward' => $reward,
        ], 'Chapter marked as completed!');
    }
}
