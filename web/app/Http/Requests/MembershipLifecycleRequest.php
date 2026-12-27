<?php

namespace App\Http\Requests;

use App\Models\Association;
use Illuminate\Foundation\Http\FormRequest;

class MembershipLifecycleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')->can('actAsOfficer', [Association::class, $this->route('association'), 'president']);
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'in:archive,restore'],
            'reason' => ['required_if:action,archive', 'nullable', 'string', 'max:500'],
        ];
    }
}
