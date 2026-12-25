<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProjectRouteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->isJson() && $this->expectsJson();
    }

    public function validationData(): array
    {
        return $this->json()->all();
    }

    public function rules(): array
    {
        return [
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'mode' => ['required', 'string', 'in:drive,walk'],
        ];
    }
}
