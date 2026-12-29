@once
    @push('styles')
        @vite('resources/css/auth/password-fields.css')
    @endpush
    @push('scripts')
        @vite('resources/js/password-fields.js')
    @endpush
@endonce

@php
    $passwordId = ($passwordPrefix ?? '').'password';
    $confirmId = isset($passwordPrefix) ? $passwordPrefix.'password-confirmation' : 'password_confirmation';
@endphp

<div class="password-fields" data-password-fields>
    @foreach (['password' => 'New password', 'password_confirmation' => 'Confirm new password'] as $field => $label)
        @php($fieldId = $field === 'password' ? $passwordId : $confirmId)
        <div class="password-entry">
            <label for="{{ $fieldId }}">{{ $label }}</label>
            <div class="password-control">
                <svg class="password-lock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <rect x="5" y="10" width="14" height="11" rx="2" />
                    <path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3" />
                </svg>
                <input id="{{ $fieldId }}" name="{{ $field }}" type="password" autocomplete="new-password"
                    aria-describedby="{{ $fieldId }}-help" minlength="12" required>
                <button hidden type="button" aria-controls="{{ $fieldId }}" aria-label="Show {{ strtolower($label) }}">
                    <x-icon name="eye" width="19" height="19" />
                </button>
            </div>
            @if ($field === 'password')
                <progress hidden max="5" value="0" aria-label="Password checklist"></progress>
                <div id="{{ $passwordId }}-help">
                    <div class="password-rule" data-rule="length">
                        <x-icon name="check" width="14" height="14" />
                        At least 12 characters
                    </div>
                    <span class="password-limit">Maximum 72 bytes. Some characters use more than one byte.</span>
                    <span class="password-tips">For a stronger password (optional)</span>
                    <ul>
                        @foreach (['lower' => 'A lowercase letter', 'upper' => 'An uppercase letter', 'number' => 'A number', 'symbol' => 'A symbol'] as $rule => $tip)
                            <li class="password-rule" data-rule="{{ $rule }}"><x-icon name="check" width="14" height="14" /> {{ $tip }}</li>
                        @endforeach
                    </ul>
                    <span class="password-message" data-password-error role="status"></span>
                </div>
            @else
                <span class="password-message" id="{{ $confirmId }}-help" data-password-match role="status"></span>
            @endif
        </div>
    @endforeach
</div>
