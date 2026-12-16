<?php

namespace App\Providers;

use App\Models\AcademicClass;
use App\Models\Chapter;
use App\Models\ClassSubject;
use App\Models\Subject;
use App\Models\Subscription;
use App\Services\CurriculumCacheService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $bumpCurriculum = static fn () => CurriculumCacheService::bumpCurriculumVersion();

        AcademicClass::saved($bumpCurriculum);
        AcademicClass::deleted($bumpCurriculum);

        Subject::saved($bumpCurriculum);
        Subject::deleted($bumpCurriculum);

        ClassSubject::saved($bumpCurriculum);
        ClassSubject::deleted($bumpCurriculum);

        Chapter::saved($bumpCurriculum);
        Chapter::deleted($bumpCurriculum);

        $bumpSubscriptions = static fn () => CurriculumCacheService::bumpSubscriptionVersion();
        Subscription::saved($bumpSubscriptions);
        Subscription::deleted($bumpSubscriptions);
    }
}
