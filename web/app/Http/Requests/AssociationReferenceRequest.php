<?php

namespace App\Http\Requests;

use App\Models\AssociationRegistrationReference;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssociationReferenceRequest extends FormRequest
{
    public function rules(): array
    {
        return self::referenceRules() + self::attachmentRules() + [
            'remove_attachment' => ['sometimes', 'accepted', 'prohibits:registration_attachment'],
        ];
    }

    public static function referenceRules(): array
    {
        return [
            'issuing_agency' => ['required', 'string', Rule::in(AssociationRegistrationReference::AGENCIES)],
            'registration_number' => ['required', 'string', 'max:150'],
        ];
    }

    public static function attachmentRules(): array
    {
        return ['registration_attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:5120']];
    }
}
