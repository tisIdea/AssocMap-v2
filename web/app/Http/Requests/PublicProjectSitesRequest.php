<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PublicProjectSitesRequest extends FormRequest
{
    public function rules(): array
    {
        return ['association' => ['sometimes', 'required', 'uuid']];
    }
}
