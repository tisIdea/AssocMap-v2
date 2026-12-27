<?php

namespace App\Http\Requests;

use App\Models\Association;
use Illuminate\Foundation\Http\FormRequest;

class SwapAssociationPositionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')?->can('managePositions', Association::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'roster_revision' => ['required', 'string', 'size:64'],
            'first_membership_id' => ['required', 'uuid'],
            'second_membership_id' => ['required', 'uuid', 'different:first_membership_id'],
        ];
    }
}
