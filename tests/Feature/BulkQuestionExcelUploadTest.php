<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Test;
use App\Models\User;
use App\Services\ExcelQuestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

class BulkQuestionExcelUploadTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Test $test;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Test Admin',
            'email' => 'exceladmin@test.com',
            'mobile' => '9999990055',
            'role' => 'admin',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);

        $subject = Subject::create([
            'name' => 'Mathematics',
            'color' => '#6D4AFF',
            'icon' => 'calculator',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $chapter = Chapter::create([
            'subject_id' => $subject->id,
            'class_level' => 10,
            'title' => 'Trigonometry',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->test = Test::create([
            'chapter_id' => $chapter->id,
            'title' => 'Trigonometry Quiz',
            'total_marks' => 10,
            'pass_marks' => 4,
            'duration_minutes' => 20,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_download_valid_xlsx_template(): void
    {
        Sanctum::actingAs($this->admin);

        $response = $this->get('/api/admin/questions/template');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $tmpFile = tempnam(sys_get_temp_dir(), 'dl_xlsx_');
        file_put_contents($tmpFile, $response->getContent());

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tmpFile) === true, 'Downloaded template must be a valid .xlsx archive.');
        $this->assertNotFalse($zip->getFromName('xl/workbook.xml'));
        $this->assertNotFalse($zip->getFromName('xl/worksheets/sheet1.xml'));
        $this->assertNotFalse($zip->getFromName('xl/worksheets/sheet2.xml'));
        $this->assertStringContainsString('question_text', (string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        @unlink($tmpFile);
    }

    public function test_admin_can_bulk_upload_questions_via_xlsx_template(): void
    {
        Sanctum::actingAs($this->admin);

        $excelService = app(ExcelQuestionService::class);
        $xlsxBinary = $excelService->buildTemplateXlsx([
            ExcelQuestionService::TEMPLATE_HEADERS,
            ['What is sin(90°)?', '0', '1', '1/2', '√3/2', 'B', 2, 1],
            ['দ্বিঘাত সমীকরণের কয়টি বীজ থাকে?', '১টি', '২টি', '৩টি', '৪টি', 'b', '', ''],
        ]);

        $file = UploadedFile::fake()->createWithContent('questions.xlsx', $xlsxBinary);

        $response = $this->post("/api/admin/tests/{$this->test->id}/questions", [
            'file' => $file,
        ], ['Accept' => 'application/json']);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data');

        $this->assertDatabaseHas('questions', [
            'test_id' => $this->test->id,
            'question_text' => 'What is sin(90°)?',
            'correct_option' => 'b',
            'marks' => 2,
        ]);

        $this->assertDatabaseHas('questions', [
            'test_id' => $this->test->id,
            'question_text' => 'দ্বিঘাত সমীকরণের কয়টি বীজ থাকে?',
            'correct_option' => 'b',
            'marks' => 1,
        ]);

        // Test total_marks should be recalculated to 2 + 1 = 3
        $this->assertEquals(3, $this->test->fresh()->total_marks);
    }

    public function test_admin_can_bulk_upload_questions_via_csv_file(): void
    {
        Sanctum::actingAs($this->admin);

        $csv = "\xEF\xBB\xBFquestion_text,option_a,option_b,option_c,option_d,correct_option,marks,sort_order\n"
            ."\"What is 5 + 5?\",8,9,10,11,c,3,1\n";

        $file = UploadedFile::fake()->createWithContent('questions.csv', $csv);

        $response = $this->post("/api/admin/tests/{$this->test->id}/questions", [
            'file' => $file,
        ], ['Accept' => 'application/json']);

        $response->assertStatus(201)
            ->assertJsonCount(1, 'data');

        $this->assertEquals(3, $this->test->fresh()->total_marks);
    }

    public function test_invalid_xlsx_rows_return_422_without_partial_insert(): void
    {
        Sanctum::actingAs($this->admin);

        $excelService = app(ExcelQuestionService::class);
        $xlsxBinary = $excelService->buildTemplateXlsx([
            ExcelQuestionService::TEMPLATE_HEADERS,
            ['Valid Q', 'A', 'B', 'C', 'D', 'a', 1, 1],
            ['Invalid Q', 'A', 'B', 'C', '', 'z', 0, 2],
        ]);

        $file = UploadedFile::fake()->createWithContent('bad_questions.xlsx', $xlsxBinary);

        $response = $this->post("/api/admin/tests/{$this->test->id}/questions", [
            'file' => $file,
        ], ['Accept' => 'application/json']);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        $this->assertEquals(0, Question::where('test_id', $this->test->id)->count());
    }
}
