<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class ReturningMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->routeIs('account.return') || $this->user()->can('manageAccounts', User::class);
    }

    public function rules(): array
    {
        $email = ['email' => 'required|string|email|max:254'];
        $identity = $email + ['birth_date' => 'required|date_format:Y-m-d'];
        $tracking = ['tracking_number' => ['required', 'string', 'max:100', 'regex:/^AM-[A-Z]{2}-\d{8}-\d{6,}-[A-F0-9]{32}$/iD']];

        return match (true) {
            $this->routeIs('account.return') => $identity + ['password' => 'required|string|max:255',
                'context' => 'required|uuid', 'tracking_number' => 'prohibited', 'membership_id' => 'prohibited', 'application_id' => 'prohibited'],
            $this->routeIs('admin.claims.roster') => $email + ['association_id' => 'required|uuid', 'search' => 'required|string|max:100'],
            $this->routeIs('admin.claims.preview') => $identity + ['source' => 'required|in:online,imported'] +
                ($this->input('source') === 'imported'
                    ? ['association_id' => 'required|uuid', 'membership_id' => 'required|uuid', 'tracking_number' => 'prohibited']
                    : $tracking + ['association_id' => 'prohibited', 'membership_id' => 'prohibited']),
            default => ['token' => 'required|uuid', 'identity_checked' => 'accepted', 'ownership_checked' => 'accepted',
                'reason' => ['required', 'string', 'max:500', 'not_regex:/\x00/']],
        };
    }
}
