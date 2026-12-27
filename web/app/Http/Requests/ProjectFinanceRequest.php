<?php

namespace App\Http\Requests;

use App\Models\AccountRole;
use App\Models\FinanceEntryType;
use App\Models\HarvestUsePurpose;
use App\Services\Project\ProductionOperation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

final class ProjectFinanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user('web');
        $project = $this->route('project');
        abort_if($project->archived_at !== null || $actor->cannot('view', $project), 404);

        $action = $this->route()->getActionMethod();
        if (in_array($action, ['resubmit', 'withdraw', 'propose'], true) && $actor->role !== AccountRole::AssociationMember) {
            return false;
        }

        return $actor->can(match ($action) {
            'review', 'correct', 'decideChange' => 'decideFinance',
            default => 'recordFinance',
        }, $project);
    }

    public function rules(): array
    {
        $fallback = [
            'fallback_reason' => ['nullable', ...$this->text(2000)],
            'fo_unavailable_reason' => ['nullable', ...$this->text(2000)],
        ];
        $action = $this->route()->getActionMethod();
        $reason = ['reason' => ['required', ...$this->text(2000)]];
        $version = ['entry_version' => ['required', 'uuid']];
        $type = $this->route('type');
        $evidence = ['evidence' => ['nullable', File::types(['jpg', 'jpeg', 'png', 'webp', 'pdf'])->max(config('project-workflow.evidence_max_kb'))]];
        $revision = $type instanceof FinanceEntryType
            ? $this->materialFields($type, 'sometimes') + ($type === FinanceEntryType::Sales ? $evidence : []) : [];
        $fields = match ($action) {
            'sale' => $this->materialFields(FinanceEntryType::Sales, 'required') + $fallback + [
                'evidence' => ['nullable', File::types(['jpg', 'jpeg', 'png', 'webp', 'pdf'])->max(config('project-workflow.evidence_max_kb'))],
            ],
            'useHarvest' => $this->materialFields(FinanceEntryType::Uses, 'required') + $fallback,
            'expense' => $this->materialFields(FinanceEntryType::Expenses, 'required') + $fallback + [
                'input_id' => ['nullable', 'required_without:cycle_id', 'uuid'],
                'cycle_id' => ['nullable', 'required_without:input_id', 'uuid'],
            ],
            'invest' => $fallback + [
                'planned_on' => ['required', ...$this->dateRules()],
                'source' => ['nullable', 'required_without:expense_id', 'prohibits:expense_id', ...$this->text(150)],
                'amount' => ['nullable', 'required_without:expense_id', 'prohibits:expense_id', ...$this->money()],
                'expense_id' => ['nullable', 'uuid'],
            ],
            'review' => $version + [
                'decision' => ['required', Rule::in(['verify', 'return'])],
                'reason' => ['required_if:decision,return', 'nullable', ...$this->text(2000)],
            ],
            'correct' => $version + $reason + $revision,
            'resubmit' => $version + $reason + $revision + $fallback,
            'withdraw' => $version + $reason + ['fallback_reason' => $fallback['fallback_reason']],
            'propose' => $version + $reason + ['kind' => ['required', 'in:correction,withdrawal'], 'fallback_reason' => $fallback['fallback_reason']]
                + ($this->input('kind') === 'correction' ? $revision : []),
            'decideChange' => $reason + ['decision' => ['required', 'in:approve,decline']],
        };

        return $fields + ['operation_key' => ['required', 'uuid']];
    }

    private function materialFields(FinanceEntryType $type, string $presence): array
    {
        $quantity = [$presence, 'numeric', 'gt:0', 'regex:/\A[0-9]{1,13}(?:\.[0-9]{1,3})?\z/'];
        $date = [$presence, ...$this->dateRules()];

        return match ($type) {
            FinanceEntryType::Sales => [
                'sale_date' => $date, 'quantity_sold' => $quantity, 'unit_price' => [$presence, ...$this->money()],
                'buyer' => ['nullable', ...$this->text(150)],
            ],
            FinanceEntryType::Uses => ['used_on' => $date, 'quantity_used' => $quantity, 'purpose' => [$presence, Rule::enum(HarvestUsePurpose::class)]],
            FinanceEntryType::Expenses => ['incurred_on' => $date, 'amount' => [$presence, ...$this->money()], 'category' => [$presence, ...$this->text(100)]],
            FinanceEntryType::Investments => [],
        };
    }

    private function dateRules(): array
    {
        return ['date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()];
    }

    private function money(): array
    {
        return ['numeric', 'gt:0', 'regex:/\A[0-9]{1,14}(?:\.[0-9]{1,2})?\z/'];
    }

    private function text(int $max): array
    {
        return ['string', "max:$max", 'not_regex:/\x00/'];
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
        $values = $this->safe()->except(['operation_key', 'evidence']);
        if ($file = $this->file('evidence')) {
            $hash = hash_file('sha256', $file->getPathname());
            if ($hash === false) {
                throw ValidationException::withMessages(['evidence' => 'The evidence file could not be read.']);
            }
            $values['evidence_sha256'] = $hash;
        }

        return new ProductionOperation(mb_strtolower($this->validated('operation_key')), 'finance_'.$this->route()->getActionMethod(), [
            'harvest' => $this->route('harvest')?->getKey(),
            'type' => $this->route('type')?->value,
            'entry' => $this->route('entry'),
        ] + ($this->route('change') ? ['change' => $this->route('change')] : [])
            + array_map(fn ($value) => $value === null ? null : (string) $value, $values));
    }
}
