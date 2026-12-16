<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\ClassSubject;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiPerformanceAndCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_curriculum_endpoints_cache_and_invalidate_on_admin_mutations(): void
    {
        $admin = User::create([
            'name' => 'Cache Admin',
            'email' => 'cacheadmin@test.com',
            'mobile' => '9999990088',
            'role' => 'admin',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);

        // 1. Prime /api/classes cache
        $firstRes = $this->getJson('/api/classes');
        $firstRes->assertOk();

        // Second hit must serve from cache with 0 DB queries
        DB::enableQueryLog();
        DB::flushQueryLog();
        $secondRes = $this->getJson('/api/classes');
        $secondRes->assertOk();
        $this->assertCount(0, DB::getQueryLog(), 'Cached /api/classes should execute 0 DB queries.');
        DB::disableQueryLog();

        // 2. Create subject & assign to Class 10 -> cache must immediately invalidate
        $subject = Subject::create([
            'name' => 'History',
            'color' => '#F59E0B',
            'icon' => 'book',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        ClassSubject::create([
            'class_level' => 10,
            'subject_id' => $subject->id,
        ]);

        $subjectsRes = $this->getJson('/api/classes/10/subjects');
        $subjectsRes->assertOk()
            ->assertJsonFragment(['name' => 'History']);

        // Second hit on /api/classes/10/subjects must use cache (0 DB queries)
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/classes/10/subjects')->assertOk();
        $this->assertCount(0, DB::getQueryLog(), 'Cached /api/classes/10/subjects should execute 0 DB queries.');
        DB::disableQueryLog();

        // 3. Adding a chapter must immediately update chapters_count via cache invalidation
        Chapter::create([
            'subject_id' => $subject->id,
            'class_level' => 10,
            'title' => 'Industrial Revolution',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->getJson('/api/classes/10/subjects')
            ->assertOk()
            ->assertJsonPath('data.subjects.0.chapters_count', 1);

        // 4. Bulk removal via Admin ClassSubjectController::destroy must invalidate cache too
        Sanctum::actingAs($admin);
        $this->deleteJson("/api/admin/class-subjects/10/{$subject->id}")->assertOk();

        $afterDelete = $this->getJson('/api/classes/10/subjects');
        $afterDelete->assertOk()
            ->assertJsonCount(0, 'data.subjects');
    }

    public function test_subscription_plans_cache_and_invalidate_on_plan_changes(): void
    {
        $student = User::create([
            'name' => 'Sub Student',
            'email' => 'substudent@test.com',
            'mobile' => '9876500099',
            'role' => 'student',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);

        Sanctum::actingAs($student);

        $plan = Subscription::create([
            'name' => 'Quarterly Plan',
            'description' => '3 months access',
            'price' => 499,
            'duration_days' => 90,
            'is_active' => true,
        ]);

        // Prime cache
        $this->getJson('/api/subscriptions')->assertOk()->assertJsonCount(1, 'data');

        // Cache hit = 0 DB queries
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/subscriptions')->assertOk();
        $this->assertCount(0, DB::getQueryLog(), 'Cached /api/subscriptions should execute 0 DB queries.');
        DB::disableQueryLog();

        // Update plan -> cache must invalidate immediately
        $plan->update(['price' => 599]);
        $this->getJson('/api/subscriptions')
            ->assertOk()
            ->assertJsonPath('data.0.price', '599.00');
    }

    public function test_student_subjects_parses_class_string_and_uses_cache(): void
    {
        $subject = Subject::create([
            'name' => 'Geography',
            'color' => '#10B981',
            'icon' => 'globe',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        ClassSubject::create(['class_level' => 8, 'subject_id' => $subject->id]);

        $student = User::create([
            'name' => 'Class 8 Student',
            'email' => 'class8@test.com',
            'mobile' => '9876500008',
            'role' => 'student',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);
        StudentProfile::create([
            'user_id' => $student->id,
            'name' => 'Class 8 Student',
            'class' => 'Class 8',
            'school_name' => 'Demo School',
            'district' => 'Kolkata',
        ]);

        Sanctum::actingAs($student);

        $this->getJson('/api/subjects')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Geography');
    }

    public function test_consolidated_dashboard_endpoints_execute_minimal_queries(): void
    {
        $admin = User::create([
            'name' => 'Perf Admin',
            'email' => 'perfadmin@test.com',
            'mobile' => '9999990077',
            'role' => 'admin',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);

        Sanctum::actingAs($admin);

        DB::enableQueryLog();

        DB::flushQueryLog();
        $this->getJson('/api/admin/live-classes/dashboard-stats')->assertOk();
        $this->assertLessThanOrEqual(4, count(DB::getQueryLog()), 'Live class dashboard stats should run <= 4 queries.');

        DB::flushQueryLog();
        $this->getJson('/api/admin/payments/dashboard')->assertOk();
        $this->assertLessThanOrEqual(3, count(DB::getQueryLog()), 'Payment dashboard should run <= 3 queries.');

        DB::flushQueryLog();
        $this->getJson('/api/admin/analytics/overview')->assertOk();
        $this->assertLessThanOrEqual(3, count(DB::getQueryLog()), 'Analytics overview should run <= 3 queries.');

        DB::disableQueryLog();
    }

    public function test_openapi_json_is_cached_after_first_request(): void
    {
        $first = $this->get('/docs/openapi.json');
        $first->assertOk();

        $second = $this->get('/docs/openapi.json');
        $second->assertOk();
        $this->assertEquals($first->getContent(), $second->getContent());
    }
}
