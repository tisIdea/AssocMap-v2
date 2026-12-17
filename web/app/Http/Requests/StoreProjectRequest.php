<?php

namespace App\Http\Requests;

use App\Models\Association;
use App\Models\Commodity;
use App\Models\ProjectApprovalDocument;
use App\Services\ProjectApprovalExtraction;
use App\Services\StockingMaterial;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user('web');

        return $actor?->is_active && in_array($actor->staff_role, ['system_admin', 'field_officer'], true);
    }

    protected function prepareForValidation(): void
    {
        $inputs = $this->input('planned_inputs');
        if (is_array($inputs)) {
            $this->merge(['planned_inputs' => array_values(array_filter($inputs, fn ($row) => ! is_array($row)
                || array_any($row, fn ($value) => $value !== null && $value !== '')))]);
        }
    }

    public function rules(): array
    {
        $optionalDate = ['nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:9999-12-31'];
        $admin = $this->user('web')?->staff_role === 'system_admin';

        return [
            'association_id' => ['bail', 'required', 'integer', 'min:1', Rule::exists(Association::class, 'id')->whereNull('archived_at')],
            'commodity_id' => ['bail', 'required', 'integer', 'min:1', Rule::exists(Commodity::class, 'id')->whereIn('name', ProjectApprovalExtraction::COMMODITIES)],
            'project_name' => ['required', 'string', 'max:255'],
            'project_acronym' => ['nullable', 'string', 'max:50'],
            'project_description' => ['nullable', 'string', 'max:4000'],
            'approval_pdf' => [
                'bail', 'required_without:approval_document_id', 'nullable', ...self::pdfRules(), 'prohibits:approval_document_id',
            ],
            'approval_document_id' => $this->user('web')?->staff_role === 'system_admin'
                ? ['bail', 'required_without:approval_pdf', 'nullable', 'integer', 'min:1', Rule::exists(ProjectApprovalDocument::class, 'id')]
                : ['prohibited'],
            'approval_reference_number' => ['exclude_without:approval_pdf', 'nullable', 'string', 'max:100'],
            'approval_issue_date' => ['exclude_without:approval_pdf', ...$optionalDate],
            'production_system' => ['required', 'string', 'max:100', 'not_regex:/[,;\/]|\s+(?:and|or)\s+/i'],
            'start_date' => $admin ? $optionalDate : ['prohibited'],
            'expected_end_date' => $admin ? [...$optionalDate, Rule::when($this->filled('start_date'), 'after_or_equal:start_date')] : ['prohibited'],
            'estimated_delivery_duration' => ['nullable', 'string', 'max:100', 'not_regex:/[\x00-\x1f\x7f]/'],
            'planned_inputs' => ['sometimes', 'array', 'max:50'],
            'planned_inputs.*' => ['required', 'array:item,quantity,unit,stock_type'],
            'planned_inputs.*.item' => ['required', 'string', 'max:150', 'not_regex:/[\x00-\x1f\x7f]/'],
            'planned_inputs.*.quantity' => ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
            'planned_inputs.*.unit' => ['required', 'string', 'max:50', 'not_regex:/[\x00-\x1f\x7f]/'],
            'planned_inputs.*.stock_type' => ['nullable', Rule::enum(StockingMaterial::class)],
        ];
    }

    public static function pdfRules(): array
    {
        return ['file', 'mimetypes:application/pdf', 'extensions:pdf', 'max:10240'];
    }

    public function messages(): array
    {
        return [
            'association_id.exists' => 'Select an existing, unarchived association.',
            'approval_pdf.required_without' => 'Upload an approval PDF or select an existing approval document.',
            'approval_pdf.mimetypes' => 'The approval document must be a PDF.',
            'approval_pdf.extensions' => 'The approval document must have a .pdf extension.',
            'approval_pdf.max' => 'The approval PDF must be 10 MB or smaller.',
            'approval_pdf.uploaded' => 'The approval PDF could not be uploaded. Select a PDF of 10 MB or smaller and try again.',
            'approval_pdf.prohibits' => 'Choose either a new approval PDF or an existing approval document.',
            'approval_document_id.required_without' => 'Select an existing approval document or upload a new PDF.',
            'approval_document_id.exists' => 'Select an existing approval document.',
        ];
    }
}
