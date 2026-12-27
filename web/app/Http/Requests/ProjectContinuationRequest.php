<?php

namespace App\Http\Requests;

use App\Models\ProjectIssueSeverity;
use App\Services\Project\Issues;
use App\Services\Project\ProductionOperation;
use App\Services\Project\ProjectStatusTransitions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

final class ProjectContinuationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user('web');
        $project = $this->route('project');
        abort_if($project->archived_at !== null || $actor->cannot('view', $project), 404);

        return $actor->can(match ($this->route()->getActionMethod()) {
            'report' => 'reportIssue',
            'assess', 'resolve' => 'assessIssue',
            'changeStatus' => ProjectStatusTransitions::ability($this->route('command')),
        }, $project);
    }

    public function rules(): array
    {
        $date = ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()];
        $text = ['required', 'string', 'max:2000', 'not_regex:/\x00/'];
        $fields = match ($this->route()->getActionMethod()) {
            'report' => [
                'category' => ['required', Rule::in(Issues::CATEGORIES)],
                'title' => ['required', 'string', 'max:150', 'not_regex:/\x00/'],
                'incident_on' => $date,
                'description' => $text,
                'photos' => ['sometimes', 'array', 'list', 'max:5'],
                'photos.*' => ['required', 'image', File::types(['jpg', 'jpeg', 'png', 'webp'])->max(config('project-workflow.evidence_max_kb'))],
            ] + array_fill_keys(array_keys(Issues::LINKS), ['nullable', 'uuid']),
            'assess' => [
                'severity' => ['required', Rule::enum(ProjectIssueSeverity::class)],
                'corrective_action' => $text,
                'follow_up' => $text,
            ],
            'resolve' => ['resolved_on' => $date, 'resolution' => $text],
            'changeStatus' => $this->statusRules($date, $text),
        };

        return $fields + ['operation_key' => ['required', 'uuid']];
    }

    private function statusRules(array $date, array $text): array
    {
        $command = $this->route('command');
        $rules = ['reason' => $text, 'status_version' => ['required', 'string', 'size:64']];
        if ($command === 'complete') {
            return $rules + ['actual_end_on' => $date, 'bfar_confirmed' => ['required', 'accepted']];
        }
        if ($command === 'reopen') {
            return $rules + ['purpose' => ['required', Rule::in(ProjectStatusTransitions::REOPEN_PURPOSES)]];
        }
        if (in_array($command, ['approve', 'withdraw', 'decline'], true)) {
            $rules['request_id'] = ['required', 'uuid'];
            $rules['kind'] = ['required', Rule::in(['suspend', 'resume'])];
        }
        if (in_array($command, ['approve', 'suspend', 'resume'], true)) {
            $rules['effective_on'] = $date;
            if ($command === 'resume' || ($command === 'approve' && $this->input('kind') === 'resume')) {
                $rules['conditions_reviewed'] = ['required', 'accepted'];
            }
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (array_keys(array_diff_key($validator->getData(), $this->rules())) as $field) {
                $validator->errors()->add($field, 'This field is not accepted for this action.');
            }
        }];
    }

    public function messages(): array
    {
        return ['photos.*.uploaded' => 'A photo could not be uploaded. Try a smaller file or remove it and submit again.'];
    }

    public function operation(): ProductionOperation
    {
        $values = array_filter($this->safe()->except(['operation_key', 'photos']), fn ($value) => $value !== null);
        foreach ($this->file('photos', []) as $photo) {
            $hash = hash_file('sha256', $photo->getPathname());
            if ($hash === false) {
                throw ValidationException::withMessages(['photos' => 'The evidence file could not be read.']);
            }
            if (in_array($hash, $values['photo_hashes'] ?? [], true)) {
                throw ValidationException::withMessages(['photos' => 'Attach each evidence photo once.']);
            }
            $values['photo_hashes'][] = $hash;
        }
        if (isset($values['bfar_confirmed'])) {
            $values['bfar_confirmed'] = true;
        }

        return new ProductionOperation(mb_strtolower($this->validated('operation_key')), 'continuation_'.($this->route('command') ?? $this->route()->getActionMethod()),
            ['issue' => $this->route('issue')] + $values);
    }
}
