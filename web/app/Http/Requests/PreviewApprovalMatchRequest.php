<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Services\ProjectApprovalExtraction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PreviewApprovalMatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')->can('reviewApprovals', Project::class);
    }

    public function rules(): array
    {
        return [
            'commodity' => ['required', Rule::in(ProjectApprovalExtraction::COMMODITIES)],
            'production_system' => ConfirmApprovalReviewRequest::productionSystemRules(),
        ];
    }
}
