<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssociationMeetingRequest extends FormRequest
{
    public function rules(): array
    {
        return match ($this->route()->getActionMethod()) {
            'schedule' => [
                'title' => ['required', 'string', 'max:150', 'not_regex:/[\x00-\x1f\x7f]/'],
                'starts_at' => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:0001-01-01', 'before:9999-12-31'],
                'location' => ['nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1f\x7f]/'],
                'qualifies_for_membership' => ['required', 'boolean'],
            ],
            'attendance' => [
                'membership_ids' => ['missing'],
                'application_ids' => ['missing'],
                'members' => ['sometimes', 'array', 'max:1000'],
                'members.*' => ['required', 'in:present,absent'],
                'applicants' => ['sometimes', 'array', 'max:1000'],
                'applicants.*' => ['required', 'in:present,absent'],
                'late_reason' => ['nullable', 'string', 'max:1000'],
                'substitution_reason' => ['nullable', 'string', 'max:1000'],
            ],
            'decide' => [
                'status' => ['required', 'in:finalized,cancelled'],
                'substitution_reason' => ['nullable', 'string', 'max:1000'],
            ],
        };
    }
}
