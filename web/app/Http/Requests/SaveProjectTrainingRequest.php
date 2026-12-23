<?php

namespace App\Http\Requests;

use App\Services\Project\TrainingSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class SaveProjectTrainingRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless($this->user('web')?->can('manageTraining', $this->route('project')), 403);
        abort_unless(TrainingSchedule::writesAvailable($this), 503, 'Training scheduling is unavailable here.');

        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach ($this->only(['title', 'description', 'venue', 'cancellation_reason']) as $field => $value) {
            if (is_string($value)) {
                $this->merge([$field => preg_replace('/^[\p{Z}\s]+|[\p{Z}\s]+$/u', '', $value) ?? $value]);
            }
        }
    }

    public function rules(): array
    {
        $key = ['operation_key' => ['required', 'uuid']];
        if ($this->routeIs('projects.training-sessions.cancel')) {
            return $key + ['cancellation_reason' => $this->text(4000)];
        }
        $metadata = ['title' => $this->text(150), 'description' => $this->text(4000), 'venue' => $this->text(500)];

        return $this->routeIs('projects.training-sessions.store') ? $key + $metadata + [
            'scheduled_on' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:9999-12-31'],
            'scheduled_time' => ['required', 'date_format:H:i'],
        ] : $key + $metadata;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff($this->keys(), [...array_keys($this->rules()), '_token'])) {
                $validator->errors()->add('training', 'This request includes fields that cannot be set for this action.');
            }
        }];
    }

    private function text(int $limit): array
    {
        return ['bail', 'required', 'string', "max:$limit", 'regex:/[^\p{Z}\s]/u', 'not_regex:/\x00/'];
    }
}
