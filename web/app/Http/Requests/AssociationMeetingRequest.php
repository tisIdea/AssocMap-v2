<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssociationMeetingRequest extends FormRequest
{
    public function rules(): array
    {
        $ids = ['nullable', 'array', 'list', 'max:1000'];
        $id = ['required', 'uuid', 'distinct'];

        return match ($this->route()->getActionMethod()) {
            'schedule' => [
                'title' => ['required', 'string', 'max:150', 'not_regex:/[\x00-\x1f\x7f]/'],
                'starts_at' => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:0001-01-01', 'before:9999-12-31'],
                'location' => ['nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1f\x7f]/'],
                'qualifies_for_membership' => ['required', 'boolean'],
            ],
            'attendance' => [
                'attendance_snapshot' => ['required', 'string', 'size:64'],
                'substitution_reason' => ['nullable', 'string', 'max:500'],
                'membership_ids' => ['missing'],
                'application_ids' => $ids, 'application_ids.*' => $id,
            ],
            'decide' => [
                'substitution_reason' => ['nullable', 'string', 'max:500'],
                'status' => ['required', 'in:finalized,cancelled'],
                'attendance_snapshot' => ['required_if:status,finalized', 'string', 'size:64'],
                'membership_ids' => ['missing'], 'application_ids' => ['missing'],
            ],
        };
    }

    public function messages(): array
    {
        return [
            'attendance_snapshot.*' => 'Reload the meeting and review the latest attendance before continuing.',
        ];
    }
}
