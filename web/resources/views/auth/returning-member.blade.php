<details hidden data-action="link">
    <summary class="self-link">Link Previous Account to New Membership</summary>
    <form method="post" action="{{ route('account.return') }}" data-returning-member class="grid gap-4">
        @csrf
        <input type="hidden" name="context">
        <p>Previously a member of another association? Use your existing AssocMap account to access your newly approved membership.</p>
        <label>Existing Account Email<input name="email" type="email" required autocomplete="username" maxlength="254"></label>
        <label>Date of Birth<input name="birth_date" type="date" required></label>
        <label>Existing Password<input name="password" type="password" required autocomplete="current-password" maxlength="255"></label>
        <button type="submit" class="public-button public-button-primary">Link My Membership</button>
        <p class="self-error" role="alert" data-return-error></p>
    </form>
</details>
