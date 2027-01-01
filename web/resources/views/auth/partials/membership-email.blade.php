@php
    $prefix = $applicationEmail ? 'public.application.email' : 'account.replacement';
    $button = $applicationEmail ? 'public-button public-button-primary' : 'activation-button';
@endphp
<div class="{{ $applicationEmail ? 'sm:col-span-2 space-y-3 text-sm' : 'activation-field' }}"
     data-mailbox data-send="{{ route($prefix.'.send') }}" data-verify="{{ route($prefix.'.verify') }}">
    <p id="mailbox-help">
        @if ($applicationEmail)
            Verify your email to receive meeting invitations and application updates. You cannot change this address after submission.
        @else
            Verify the new sign-in email before requesting administrator review. Your original application email stays the same.
        @endif
    </p>
    <button type="button" class="{{ $button }}" data-mailbox-send>Send verification code</button>
    <div data-mailbox-challenge hidden>
        <label for="mailbox-code">Eight-digit email code</label>
        <input id="mailbox-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="8"
               class="{{ $applicationEmail ? 'my-2 block min-h-12 w-full max-w-xs rounded-lg border border-slate-300 px-4' : '' }}"
               aria-describedby="mailbox-status" data-mailbox-code>
        <button type="button" class="{{ $button }}" data-mailbox-verify>Verify email</button>
    </div>
    <p id="mailbox-status" role="status" aria-live="polite" data-mailbox-status></p>
</div>
<script src="{{ asset('js/membership-email.js') }}" defer></script>
