<?php

namespace App\Http\Requests;

use App\Models\Association;
use App\Models\AssociationPosition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeAssociationPositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')?->can('managePositions', Association::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'membership_id' => ['required', 'uuid'],
            'position' => ['sometimes', 'required', Rule::enum(AssociationPosition::class)],
            'outgoing_position' => [
                Rule::prohibitedIf(fn () => $this->input('position') === AssociationPosition::Member->value),
                'sometimes', 'required', Rule::enum(AssociationPosition::class),
            ],
        ];
    }
}
