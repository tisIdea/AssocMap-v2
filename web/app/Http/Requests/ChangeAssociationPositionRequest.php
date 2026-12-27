<?php

namespace App\Http\Requests;

use App\Models\AssociationPosition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeAssociationPositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')?->can('managePositions', $this->route('association')) ?? false;
    }

    public function rules(): array
    {
        return [
            'membership_id' => ['required', 'uuid'],
            'roster_revision' => ['required', 'string', 'size:64'],
            'reason' => ['required_if:position,member', 'prohibited_unless:position,member', 'string', 'max:500'],
            'position' => ['sometimes', 'required', Rule::enum(AssociationPosition::class)],
            'outgoing_position' => [
                Rule::prohibitedIf(fn () => $this->input('position') === AssociationPosition::Member->value),
                'sometimes', 'required', Rule::enum(AssociationPosition::class),
            ],
        ];
    }
}
