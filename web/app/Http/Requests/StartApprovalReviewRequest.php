<?php

namespace App\Http\Requests;

use App\Models\AccountRole;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StartApprovalReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')->can('reviewApprovals', Project::class);
    }

    public function rules(): array
    {
        return [
            'association_id' => [
                Rule::requiredIf(fn () => $this->filled('approval_document_id')
                    && $this->user('web')->recognizedRole() === AccountRole::FieldOfficer),
                'nullable', 'uuid',
            ],
            'approval_document_id' => ['required_without:approval_pdf', 'nullable', 'uuid'],
            'approval_pdf' => [
                'bail', 'required_without:approval_document_id', 'nullable', 'prohibits:approval_document_id',
                'file', 'max:10240', 'extensions:pdf', 'mimetypes:application/pdf',
                static function ($attribute, $pdf, $fail): void {
                    if (@file_get_contents($pdf->getPathname(), length: 5) !== '%PDF-') {
                        $fail('Upload a valid approval PDF.');
                    }
                },
            ],
        ];
    }
}
