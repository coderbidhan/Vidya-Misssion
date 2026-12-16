<?php

namespace App\Http\Requests\Admin;

use App\Models\LiveClass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateLiveClassStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'in:scheduled,live,completed,cancelled'],
            'recording_url' => ['nullable', 'url', 'max:1000'],
            'cancellation_reason' => ['nullable', 'string', 'max:500'],
            'is_published' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            if (! empty($this->recording_url)) {
                $scheme = parse_url(trim($this->recording_url), PHP_URL_SCHEME);
                if (strtolower((string) $scheme) !== 'https') {
                    $validator->errors()->add('recording_url', 'The recording URL must use a secure HTTPS protocol.');
                }
            }

            $classId = $this->route('id') ?? $this->route('live_class');
            $liveClass = $classId ? LiveClass::find($classId) : null;

            if (! $liveClass) {
                return;
            }

            $targetStatus = $this->input('status');
            $currentStatus = $liveClass->status;

            if ($targetStatus === 'live') {
                if (! $liveClass->canGoLive() && $currentStatus !== 'live') {
                    $validator->errors()->add('status', "Cannot mark a '{$currentStatus}' class as live. Please reschedule it first.");
                } elseif (empty($liveClass->meeting_url)) {
                    $validator->errors()->add('status', 'Cannot go live without a valid meeting URL. Please assign a meeting link first.');
                }
            }

            if ($targetStatus === 'completed' && ! $liveClass->canComplete() && $currentStatus !== 'completed') {
                $validator->errors()->add('status', "Cannot mark a '{$currentStatus}' class as completed.");
            }

            if ($targetStatus === 'cancelled') {
                if (! $liveClass->canCancel() && $currentStatus !== 'cancelled') {
                    $validator->errors()->add('status', "Cannot cancel a '{$currentStatus}' class.");
                }
            }

            if ($targetStatus === 'scheduled' && ! in_array($currentStatus, ['scheduled', 'cancelled'], true)) {
                $validator->errors()->add('status', "Cannot revert a '{$currentStatus}' class back to scheduled.");
            }
        });
    }
}
