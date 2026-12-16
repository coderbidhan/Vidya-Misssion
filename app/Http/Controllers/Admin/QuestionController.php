<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkQuestionsRequest;
use App\Http\Requests\Admin\QuestionRequest;
use App\Models\Question;
use App\Models\Test;
use App\Services\ExcelQuestionService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class QuestionController extends Controller
{
    use ApiResponse;

    /**
     * Download the official Excel (.xlsx) template for bulk question upload.
     *
     * GET /api/admin/questions/template
     */
    public function downloadTemplate(ExcelQuestionService $excelService): Response
    {
        $binary = $excelService->buildTemplateXlsx();

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="vidyamission_questions_template.xlsx"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Bulk add questions to a test (supports Excel .xlsx / .csv file upload or JSON payload).
     *
     * POST /api/admin/tests/{id}/questions
     */
    public function bulkStore(BulkQuestionsRequest $request, int $testId, ExcelQuestionService $excelService): JsonResponse
    {
        $test = Test::findOrFail($testId);

        $rawQuestions = $request->hasFile('file')
            ? $excelService->parseUploadedFile($request->file('file'))
            : $request->input('questions', []);

        $nextSort = ((int) Question::where('test_id', $test->id)->max('sort_order')) + 1;
        $now = now();

        $questions = collect($rawQuestions)->values()->map(fn ($q, $index) => [
            'test_id' => $test->id,
            'question_text' => strip_tags((string) $q['question_text']),
            'option_a' => strip_tags((string) $q['option_a']),
            'option_b' => strip_tags((string) $q['option_b']),
            'option_c' => strip_tags((string) $q['option_c']),
            'option_d' => strip_tags((string) $q['option_d']),
            'correct_option' => strtolower((string) $q['correct_option']),
            'marks' => isset($q['marks']) ? (int) $q['marks'] : 1,
            'sort_order' => isset($q['sort_order']) ? (int) $q['sort_order'] : ($nextSort + $index),
            'created_at' => $now,
            'updated_at' => $now,
        ])->toArray();

        DB::transaction(function () use ($questions, $test) {
            foreach (array_chunk($questions, 250) as $chunk) {
                Question::insert($chunk);
            }

            $totalMarks = (int) Question::where('test_id', $test->id)->sum('marks');
            $test->update(['total_marks' => $totalMarks]);
        });

        return $this->successResponse(
            Question::where('test_id', $test->id)->orderBy('sort_order')->get()->makeVisible('correct_option'),
            count($questions).' questions added.',
            201
        );
    }

    /**
     * Update a single question.
     *
     * PUT /api/admin/questions/{id}
     */
    public function update(QuestionRequest $request, int $id): JsonResponse
    {
        $question = Question::findOrFail($id);
        $data = $request->validated();

        foreach (['question_text', 'option_a', 'option_b', 'option_c', 'option_d'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = strip_tags($data[$field]);
            }
        }

        $question->update($data);

        // Recalculate total_marks if marks changed
        if ($request->has('marks')) {
            $totalMarks = Question::where('test_id', $question->test_id)->sum('marks');
            $question->test->update(['total_marks' => $totalMarks]);
        }

        return $this->successResponse($question->fresh()->makeVisible('correct_option'), 'Question updated.');
    }

    /**
     * Delete a single question.
     *
     * DELETE /api/admin/questions/{id}
     */
    public function destroy(int $id): JsonResponse
    {
        $question = Question::findOrFail($id);
        $testId = $question->test_id;
        $question->delete();

        // Recalculate total_marks
        $totalMarks = Question::where('test_id', $testId)->sum('marks');
        Test::find($testId)?->update(['total_marks' => $totalMarks]);

        return $this->successResponse(null, 'Question deleted.');
    }
}
