<?php

namespace App\Http\Requests;

use App\Services\AccountAudit;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WorkspaceLoginRequest extends FormRequest
{
    public const FAILURE = 'Invalid email or password';

    public static function normalizedEmail(Request $request): string
    {
        $value = $request->input('email');

        return is_string($value) ? Str::lower(trim($value)) : '';
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => self::normalizedEmail($this)]);
    }

    public function rules(): array
    {
        return ['email' => ['required', 'email:rfc', 'max:255'], 'password' => ['required', 'string', 'max:4096']];
    }

    protected function failedValidation(Validator $validator): never
    {
        app(AccountAudit::class)->record('login_failed');

        throw new HttpResponseException($this->failureResponse());
    }

    public function failureResponse(): \Symfony\Component\HttpFoundation\Response
    {
        if ($this->expectsJson()) {
            return response()->json(['message' => self::FAILURE], 422);
        }

        return redirect()->route($this->routeIs('account.login.store') ? 'account.login' : 'login')
            ->withErrors(['email' => self::FAILURE])->withInput(['email' => Str::limit(self::normalizedEmail($this), 255, '')]);
    }
}
