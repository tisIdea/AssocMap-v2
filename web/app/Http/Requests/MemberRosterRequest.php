<?php

namespace App\Http\Requests;

use App\Models\AssociationPosition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MemberRosterRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:150'],
            'position' => ['nullable', Rule::enum(AssociationPosition::class)],
            'status' => ['sometimes', 'in:archived'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ];
    }
}
