<?php

namespace App\Http\Requests;

use App\Support\MembershipDeclineReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MembershipApplicationRequest extends FormRequest
{
    public function rules(): array
    {
        return match ($this->route()->getActionMethod()) {
            'setOpen' => ['open' => ['required', 'boolean']],
            'verify' => [
                'verified' => ['accepted'],
            ],
            'decide' => [
                'decision' => ['required', 'in:approved,declined'],
                'decline_reason' => ['exclude_unless:decision,declined', 'required', Rule::enum(MembershipDeclineReason::class)],
            ],
        };
    }
}
