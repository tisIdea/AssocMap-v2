<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PreviewAssociationRosterRequest extends FormRequest
{
    public function rules(): array
    {
        return ['members_csv' => StoreAssociationRequest::csvRules()];
    }
}
