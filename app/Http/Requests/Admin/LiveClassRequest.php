<?php

namespace App\Http\Requests\Admin;

use App\Models\Chapter;
use App\Models\LiveClass;
use App\Models\User;
use App\Services\MeetingProviderService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class LiveClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isCreate = $this->isMethod('POST');

        return [
            'class_level' => ['nullable', 'integer', 'min:1', 'max:12'],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'chapter_id' => ['nullable', 'integer', 'exists:chapters,id'],
            'teacher_id' => ['required', 'integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'learning_objectives' => ['nullable', 'string', 'max:5000'],
            'platform' => ['required', 'in:google_meet,zoom,teams,youtube_live,other'],
            'meeting_url' => ['required', 'url', 'max:1000'],
            'meeting_id' => ['nullable', 'string', 'max:100'],
            'scheduled_at' => [
                'required',
                'date',
                $isCreate ? 'after_or_equal:'.now()->subMinutes(5)->toDateTimeString() : 'date',
            ],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'timezone' => ['nullable', 'string', 'max:50', 'timezone:all'],
            'status' => ['nullable', 'in:scheduled,live,completed,cancelled'],
            'is_published' => ['nullable', 'boolean'],
            'recording_url' => ['nullable', 'url', 'max:1000'],
            'cancellation_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            // 1. Ensure at least chapter_id OR (class_level and subject_id) is provided
            if (empty($this->chapter_id) && (empty($this->class_level) || empty($this->subject_id))) {
                $validator->errors()->add('chapter_id', 'Please select either a chapter, or both a class level and subject.');
            }

            // 1b. Validate chapter belongs to selected class_level and subject_id if both are supplied
            if (! empty($this->chapter_id)) {
                $chapter = Chapter::find($this->chapter_id);
                if ($chapter) {
                    if ($this->filled('subject_id') && (int) $chapter->subject_id !== (int) $this->subject_id) {
                        $validator->errors()->add('chapter_id', 'The selected chapter does not belong to the chosen subject.');
                    }
                    if ($this->filled('class_level') && $chapter->class_level !== null && (int) $chapter->class_level !== (int) $this->class_level) {
                        $validator->errors()->add('chapter_id', 'The selected chapter does not belong to the chosen class level.');
                    }
                }
            }

            // 2. Validate teacher role and active status
            if ($this->teacher_id) {
                $teacher = User::find($this->teacher_id);
                if ($teacher && ! in_array($teacher->role, ['teacher', 'admin'])) {
                    $validator->errors()->add('teacher_id', 'The assigned user must have a teacher or admin role.');
                } elseif ($teacher && ! $teacher->is_active) {
                    $validator->errors()->add('teacher_id', 'The selected teacher account is inactive.');
                }
            }

            // 3. Validate meeting URL security and provider format
            if (! empty($this->meeting_url)) {
                $validation = MeetingProviderService::validateMeetingUrl($this->meeting_url, $this->platform);
                if (! $validation['valid']) {
                    $validator->errors()->add('meeting_url', $validation['error'] ?? 'Invalid meeting URL.');
                }
            }

            // 3b. Validate recording URL uses HTTPS if provided
            if (! empty($this->recording_url)) {
                $scheme = parse_url(trim($this->recording_url), PHP_URL_SCHEME);
                if (strtolower((string) $scheme) !== 'https') {
                    $validator->errors()->add('recording_url', 'The recording URL must use a secure HTTPS protocol.');
                }
            }

            // 4. Check teacher schedule overlap only for active statuses (scheduled / live)
            $classId = $this->route('id') ?? $this->route('live_class');
            $existingClass = $classId ? LiveClass::find($classId) : null;
            $targetStatus = $this->input('status') ?? $existingClass?->status ?? 'scheduled';

            if (in_array($targetStatus, ['scheduled', 'live'], true) && $this->teacher_id && $this->scheduled_at && $this->duration_minutes) {
                $start = Carbon::parse($this->scheduled_at)->utc();
                $end = $start->copy()->addMinutes((int) $this->duration_minutes);

                $candidates = LiveClass::where('teacher_id', $this->teacher_id)
                    ->whereIn('status', ['scheduled', 'live'])
                    ->when($classId, fn ($q) => $q->where('id', '!=', $classId))
                    ->where('scheduled_at', '<', $end)
                    ->get(['id', 'scheduled_at', 'ends_at', 'duration_minutes']);

                $overlapExists = $candidates->contains(function (LiveClass $other) use ($start) {
                    $otherEnd = $other->ends_at
                        ? $other->ends_at->copy()->utc()
                        : $other->scheduled_at->copy()->utc()->addMinutes((int) ($other->duration_minutes ?? 60));

                    return $otherEnd->gt($start);
                });

                if ($overlapExists) {
                    $validator->errors()->add('teacher_id', 'The selected teacher already has another live class scheduled during this time window.');
                }
            }
        });
    }
}
