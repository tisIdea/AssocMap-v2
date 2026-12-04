<?php

namespace App\Http\Requests;

use App\Models\Barangay;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreAssociationRequest extends FormRequest
{
    public function rules(): array
    {
        return AssociationReferenceRequest::referenceRules() + [
            'name' => ['required', 'string', 'max:255'],
            'acronym' => ['nullable', 'string', 'max:50'],
            'municipality_id' => ['required', 'integer', 'min:1'],
            'barangay_id' => ['required', 'integer', 'min:1'],
            'field_officer_id' => ['required', 'integer', 'min:1'],
            'established_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'members_csv' => ['required', 'file', 'extensions:csv', 'max:2048'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['municipality_id', 'barangay_id'])) {
                return;
            }

            if (! Barangay::query()->inCebuMunicipality($this->input('municipality_id'))->whereKey($this->input('barangay_id'))->exists()) {
                $validator->errors()->add('barangay_id', 'Select a barangay in the selected Cebu municipality.');
            }
        }];
    }
}
