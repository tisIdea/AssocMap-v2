<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\ProjectInputCategory;
use App\Services\ProjectApprovalExtraction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ConfirmApprovalReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')->can('reviewApprovals', Project::class);
    }

    public function rules(): array
    {
        return [
            'bfar_approved' => ['required', 'accepted'],
            'reviewed' => ['required', 'accepted'],
            'project_index' => ['nullable', 'integer', 'min:0'],
            'new_intervention_confirmed' => ['sometimes', 'accepted'],
            'project_name' => ['required', 'string', 'max:200'],
            'commodity' => ['required', Rule::in(ProjectApprovalExtraction::COMMODITIES)],
            'production_system' => self::productionSystemRules(),
            'expected_project_id' => ['sometimes', 'nullable', 'uuid'],
            'project_duration' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,3} (?:days?|weeks?|months?|years?)\z/i'],
            'target_units' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'program_year' => ['required', 'integer', 'between:1,9999'],
            'issue_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'review_note' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'lines.*' => ['required', 'array:suggestion_index,item,unit,category,quantity,source_reference,review_note'],
            'lines.*.suggestion_index' => ['nullable', 'integer', 'min:0', 'distinct'],
            'lines.*.item' => ['required', 'string', 'max:150'],
            'lines.*.unit' => ['required', 'string', 'max:50'],
            'lines.*.category' => ['required', Rule::enum(ProjectInputCategory::class)],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:9999999999999.999'],
            'lines.*.source_reference' => ['nullable', 'string', 'max:150'],
            'lines.*.review_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public static function productionSystemRules(): array
    {
        return ['required', 'string', 'max:100', 'regex:/\A[\pL][\pL\pN .()\-]{1,99}\z/u', 'not_regex:/\s+(?:and|or)\s+/i'];
    }
}
