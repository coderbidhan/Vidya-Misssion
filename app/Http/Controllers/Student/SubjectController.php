<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use App\Services\CurriculumCacheService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubjectController extends Controller
{
    use ApiResponse;

    /**
     * List subjects for the authenticated student's class level.
     * If the student has a class set in their profile, only subjects
     * assigned to that class (via class_subjects) are returned.
     * Falls back to all subjects if no class is set.
     *
     * GET /api/subjects
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $studentClassRaw = $user->studentProfile?->class;
        $studentClassLevel = null;

        if ($studentClassRaw !== null && $studentClassRaw !== '') {
            if (is_numeric($studentClassRaw)) {
                $studentClassLevel = (int) $studentClassRaw;
            } elseif (preg_match('/(\d+)/', (string) $studentClassRaw, $matches)) {
                $studentClassLevel = (int) $matches[1];
            }
        }

        $cacheKey = $studentClassLevel ? "student_subjects:class_{$studentClassLevel}" : 'student_subjects:all';

        $subjects = CurriculumCacheService::rememberCurriculum($cacheKey, function () use ($studentClassLevel) {
            $query = Subject::where('subjects.is_active', true)
                ->orderBy('subjects.sort_order');

            if ($studentClassLevel) {
                $query->whereExists(function ($q) use ($studentClassLevel) {
                    $q->selectRaw('1')
                        ->from('class_subjects')
                        ->whereColumn('class_subjects.subject_id', 'subjects.id')
                        ->where('class_subjects.class_level', $studentClassLevel);
                });
            }

            return $query->get(['subjects.id', 'subjects.name', 'subjects.color', 'subjects.icon', 'subjects.sort_order'])->all();
        });

        return $this->successResponse($subjects);
    }
}
