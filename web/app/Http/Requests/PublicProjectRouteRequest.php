<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PublicProjectRouteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'mode' => ['required', 'in:drive,walk'],
        ];
    }
}
