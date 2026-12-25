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
                'membership_ids' => ['missing'],
                'application_ids' => $ids, 'application_ids.*' => $id,
            ],
            'decide' => [
                'status' => ['required', 'in:finalized,cancelled'],
                'attendance_snapshot' => ['sometimes', 'string', 'size:64'],
                'membership_ids' => ['missing'], 'application_ids' => ['missing'],
            ],
        };
    }
}
