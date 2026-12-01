<?php

namespace App\Http\Requests;

use App\Models\Association;
use App\Models\Commodity;
use App\Models\Project;
use App\Models\ProjectApprovalDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    public function rules(): array
    {
        $optionalDate = ['nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'];

        return [
            'association_id' => ['bail', 'required', 'integer', 'min:1', Rule::exists(Association::class, 'id')->whereNull('archived_at')],
            'commodity_id' => ['bail', 'nullable', 'integer', 'min:1', Rule::exists(Commodity::class, 'id')],
            'project_code' => ['bail', 'required', 'string', 'max:50', 'regex:/\S/u', Rule::unique(Project::class, 'project_code')],
            'project_name' => ['required', 'string', 'max:255'],
            'project_description' => ['nullable', 'string', 'max:4000'],
            'approval_pdf' => [
                'bail', 'required_without:approval_document_id', 'nullable', 'file',
                'mimetypes:application/pdf', 'extensions:pdf', 'max:10240', 'prohibits:approval_document_id',
            ],
            'approval_document_id' => ['bail', 'required_without:approval_pdf', 'nullable', 'integer', 'min:1', Rule::exists(ProjectApprovalDocument::class, 'id')],
            'approval_reference_number' => ['exclude_without:approval_pdf', 'nullable', 'string', 'max:100'],
            'approval_issue_date' => ['exclude_without:approval_pdf', ...$optionalDate],
            'production_system' => ['nullable', 'string', 'max:100'],
            'start_date' => $optionalDate,
            'expected_end_date' => [...$optionalDate, Rule::when($this->filled('start_date'), 'after_or_equal:start_date')],
            'target_units' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'unit_label' => ['nullable', 'string', 'max:50'],
            'expected_production' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'production_unit' => ['nullable', 'string', 'max:50'],
            'expected_income' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
        ];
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
