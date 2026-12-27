<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReturningMemberRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => 'required|email|max:254', 'birth_date' => 'required|date_format:Y-m-d',
            'tracking_number' => ['required', 'string', 'max:100', 'regex:/^AM-[A-Z]{2}-\d{8}-\d{6,}-[A-F0-9]{32}$/iD'],
        ] + ($this->routeIs('admin.claims.return') ? ['identity_checked' => 'accepted', 'reason' => 'required|string|max:500'] : ['password' => 'required|string|max:255']);
    }
}
