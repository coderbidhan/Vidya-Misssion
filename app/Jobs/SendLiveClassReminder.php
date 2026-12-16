<?php

namespace App\Jobs;

use App\Mail\LiveClassReminderMail;
use App\Models\LiveClass;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendLiveClassReminder implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /**
     * Execute the job.
     * Sends a reminder 30 minutes before each scheduled live class.
     * Runs every minute via the scheduler.
     */
    public function handle(): void
    {
        // Exact 1-minute window [29m59s .. 30m59s] aligned with everyMinute() schedule to prevent duplicate emails
        $windowStart = now()->addMinutes(30)->startOfMinute();
        $windowEnd = $windowStart->copy()->endOfMinute();

        LiveClass::where('status', 'scheduled')
            ->where('is_published', true)
            ->whereBetween('scheduled_at', [$windowStart, $windowEnd])
            ->with(['teacher:id,name,email', 'subject:id,name', 'chapter.subject'])
            ->chunk(50, function ($classes) {
                foreach ($classes as $class) {
                    $classLevel = $class->class_level ?? $class->chapter?->class_level;

                    LiveClass::activeStudentsQuery($classLevel)
                        ->whereNotNull('email')
                        ->where(function ($q) {
                            $q->whereNotNull('trial_starts_at')
                                ->orWhereHas('userSubscriptions', function ($sub) {
                                    $sub->where('payment_status', 'completed')
                                        ->where('ends_at', '>=', now());
                                });
                        })
                        ->chunk(100, function ($students) use ($class) {
                            foreach ($students as $student) {
                                Mail::to($student->email)->send(new LiveClassReminderMail($student, $class));
                            }
                        });
                }
            });
    }
}
