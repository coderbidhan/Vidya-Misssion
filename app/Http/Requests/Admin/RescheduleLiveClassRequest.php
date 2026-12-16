<?php

namespace App\Http\Requests\Admin;

use App\Models\LiveClass;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RescheduleLiveClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'scheduled_at' => ['required', 'date', 'after_or_equal:'.now()->subMinutes(5)->toDateTimeString()],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'reschedule_reason' => ['nullable', 'string', 'max:500'],
            'notify_students' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            $classId = $this->route('id') ?? $this->route('live_class');
            $liveClass = LiveClass::find($classId);

            if (! $liveClass) {
                return;
            }

            if (! $liveClass->canReschedule()) {
                $validator->errors()->add('status', "Cannot reschedule a live class that is currently '{$liveClass->status}'.");

                return;
            }

            if ($liveClass->teacher_id && $this->scheduled_at) {
                $duration = $this->duration_minutes ?? $liveClass->duration_minutes ?? 60;
                $start = Carbon::parse($this->scheduled_at)->utc();
                $end = $start->copy()->addMinutes((int) $duration);

                $candidates = LiveClass::where('teacher_id', $liveClass->teacher_id)
                    ->whereIn('status', ['scheduled', 'live'])
                    ->where('id', '!=', $liveClass->id)
                    ->where('scheduled_at', '<', $end)
                    ->get(['id', 'scheduled_at', 'ends_at', 'duration_minutes']);

                $overlapExists = $candidates->contains(function (LiveClass $other) use ($start) {
                    $otherEnd = $other->ends_at
                        ? $other->ends_at->copy()->utc()
                        : $other->scheduled_at->copy()->utc()->addMinutes((int) ($other->duration_minutes ?? 60));

                    return $otherEnd->gt($start);
                });

                if ($overlapExists) {
                    $validator->errors()->add('scheduled_at', 'The assigned teacher has a scheduling conflict during this new time window.');
                }
            }
        });
    }
}
