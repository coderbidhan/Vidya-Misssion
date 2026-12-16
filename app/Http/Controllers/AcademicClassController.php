<?php

namespace App\Http\Controllers;

use App\Models\AcademicClass;
use App\Models\Chapter;
use App\Models\ClassSubject;
use App\Models\Subject;
use App\Services\CurriculumCacheService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AcademicClassController extends Controller
{
    use ApiResponse;

    /**
     * List all academic classes with curriculum summary metadata.
     *
     * GET /api/classes
     */
    public function index(Request $request): JsonResponse
    {
        $classes = CurriculumCacheService::rememberCurriculum('classes:index', function () {
            // Pre-fetch counts to prevent N+1 queries
            $subjectCounts = ClassSubject::selectRaw('class_level, count(*) as count')
                ->whereHas('subject', fn ($q) => $q->where('is_active', true))
                ->groupBy('class_level')
                ->pluck('count', 'class_level');

            $chapterCounts = Chapter::selectRaw('class_level, count(*) as count')
                ->where('is_active', true)
                ->whereNotNull('class_level')
                ->groupBy('class_level')
                ->pluck('count', 'class_level');

            $dbClasses = AcademicClass::where('is_active', true)->ordered()->get();

            if ($dbClasses->isNotEmpty()) {
                return $dbClasses->map(function ($c) use ($subjectCounts, $chapterCounts) {
                    $level = $c->class_level;

                    return [
                        'class_level' => $level,
                        'name' => $c->name,
                        'display_name' => $c->display_name ?: $c->name,
                        'board' => $c->board,
                        'curriculum' => $c->curriculum,
                        'stage' => $c->stage,
                        'stream' => $c->stream,
                        'icon' => $c->icon ?: '🏫',
                        'subjects_count' => (int) ($subjectCounts[$level] ?? 0),
                        'chapters_count' => (int) ($chapterCounts[$level] ?? 0),
                        'is_active' => true,
                    ];
                })->values()->all();
            }

            $maxClass = 10;
            $classes = [];
            for ($level = 1; $level <= $maxClass; $level++) {
                $classes[] = [
                    'class_level' => $level,
                    'name' => "Class {$level}",
                    'display_name' => "Class {$level} (Standard {$level})",
                    'board' => 'WBBSE',
                    'curriculum' => 'West Bengal Board (WBBSE)',
                    'stage' => match (true) {
                        $level <= 4 => 'Primary',
                        $level <= 8 => 'Upper Primary',
                        default => 'Secondary (Madhyamik)',
                    },
                    'subjects_count' => (int) ($subjectCounts[$level] ?? 0),
                    'chapters_count' => (int) ($chapterCounts[$level] ?? 0),
                    'is_active' => true,
                ];
            }

            return $classes;
        });

        return $this->successResponse($classes, 'Academic classes retrieved successfully.');
    }

    /**
     * List all active subjects mapped to a specific class level.
     *
     * GET /api/classes/{classLevel}/subjects
     */
    public function subjects(Request $request, int $classLevel): JsonResponse
    {
        if ($classLevel < 1 || $classLevel > 12) {
            return $this->errorResponse('Invalid class level. Must be between 1 and 12.', 422, 'INVALID_CLASS_LEVEL');
        }

        $subjects = CurriculumCacheService::rememberCurriculum("classes:{$classLevel}:subjects", function () use ($classLevel) {
            return Subject::where('subjects.is_active', true)
                ->whereExists(function ($q) use ($classLevel) {
                    $q->selectRaw('1')
                        ->from('class_subjects')
                        ->whereColumn('class_subjects.subject_id', 'subjects.id')
                        ->where('class_subjects.class_level', $classLevel);
                })
                ->withCount(['chapters' => fn ($q) => $q->where('class_level', $classLevel)->where('is_active', true)])
                ->orderBy('subjects.sort_order')
                ->get(['subjects.id', 'subjects.name', 'subjects.color', 'subjects.icon', 'subjects.sort_order'])
                ->map(fn ($subject) => [
                    'id' => $subject->id,
                    'name' => $subject->name,
                    'color' => $subject->color,
                    'icon' => $subject->icon,
                    'sort_order' => $subject->sort_order,
                    'class_level' => $classLevel,
                    'chapters_count' => $subject->chapters_count,
                ])
                ->values()
                ->all();
        });

        return $this->successResponse([
            'class_level' => $classLevel,
            'class_name' => "Class {$classLevel}",
            'subjects' => $subjects,
        ], "Subjects for Class {$classLevel} retrieved successfully.");
    }
}
