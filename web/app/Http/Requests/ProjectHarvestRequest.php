<?php

namespace App\Http\Requests;

use App\Models\HarvestWeightBasis;
use App\Models\ProjectHarvestKind;
use App\Services\Project\ProductionLosses;
use App\Services\Project\ProductionOperation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class ProjectHarvestRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user('web');
        $project = $this->route('project');
        abort_if($project->archived_at !== null || $actor->cannot('view', $project), 404);
        abort_if($this->route('cycle')->project_id !== $project->id, 404);
        abort_if($this->route('harvest') && $this->route('harvest')->cycle_id !== $this->route('cycle')->id, 404);

        return $actor->can(match ($this->route()->getActionMethod()) {
            'store' => 'recordHarvest',
            'reportLoss' => 'reportLoss',
            'decideLoss' => ProductionLosses::ability($this->route('action')),
            'correct' => 'correctEntry',
        }, $project);
    }

    public function rules(): array
    {
        $date = ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()];
        $text = ['string', 'max:2000', 'not_regex:/\x00/'];
        $harvest = [
            'harvest_date' => $date,
            'quantity' => ['required', 'numeric', 'gt:0', 'regex:/\A[0-9]{1,13}(?:\.[0-9]{1,3})?\z/'],
            'operation_key' => ['required', 'uuid'],
        ];

        return match ($this->route()->getActionMethod()) {
            'store' => $harvest + [
                'kind' => ['required', Rule::enum(ProjectHarvestKind::class)],
                'weight_basis' => ['nullable', Rule::enum(HarvestWeightBasis::class)],
                'remarks' => ['nullable', ...$text],
                'fallback_reason' => ['nullable', ...$text],
                'fo_unavailable_reason' => ['nullable', ...$text],
            ],
            'correct' => $harvest + ['reason' => ['required', ...$text]],
            'decideLoss' => [
                'version' => ['required', 'uuid'],
                'operation_key' => ['required', 'uuid'],
                'reason' => ['required', ...$text],
            ] + ($this->route('action') === 'direct' ? [] : ['issue_id' => ['required', 'uuid']])
                + match ($this->route('action')) {
                    'resubmit' => [
                        'incident_on' => $date,
                        'title' => ['required', 'string', 'max:150', 'not_regex:/\x00/'],
                        'description' => ['required', ...$text],
                    ],
                    'direct', 'confirm' => ['reviewed_kg' => ['required', 'numeric', 'min:0']]
                        + ($this->route('action') === 'direct' ? ['incident_on' => $date] : []),
                    default => [],
                },
            'reportLoss' => [
                'operation_key' => ['sometimes', 'required', 'uuid'],
                'incident_on' => $date,
                'title' => ['required', 'string', 'max:150', 'not_regex:/\x00/'],
                'description' => ['required', ...$text],
            ],
        };
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (array_keys(array_diff_key($validator->getData(), $this->rules())) as $field) {
                $validator->errors()->add($field, 'This field is not accepted for this action.');
            }
        }];
    }

    public function operation(): ProductionOperation
    {
        $values = array_filter($this->safe()->except('operation_key'), fn ($value) => $value !== null);

        return new ProductionOperation(mb_strtolower($this->validated('operation_key')), 'harvest_'.$this->route()->getActionMethod().$this->route('action'), [
            'cycle' => $this->route('cycle')->getKey(),
            'harvest' => $this->route('harvest')?->getKey(),
        ] + array_map(fn ($value) => (string) $value, $values));
    }
}
