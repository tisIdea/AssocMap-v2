<?php

namespace App\Http\Requests;

use App\Models\Municipality;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreBarangayRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'municipality_id' => ['bail', 'required', 'integer', 'min:1', $this->cebuMunicipality(...)],
            'name' => ['required', 'string', 'max:255'],
            'psgc_code' => ['required', 'string', 'regex:/\A[0-9]{10}\z/'],
        ];
    }

    public function messages(): array
    {
        return ['psgc_code.regex' => 'Enter a 10-digit PSGC code.'];
    }

    private function cebuMunicipality(string $attribute, mixed $value, Closure $fail): void
    {
        if (! Municipality::query()->inCebu()->whereKey($value)->exists()) {
            $fail('Select an existing Cebu municipality.');
        }
    }
}
