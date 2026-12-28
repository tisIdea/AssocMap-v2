@extends('layouts.admin')
@section('title', 'Link an Existing Account')
@section('content')
    <x-admin.page-header title="Link an Existing Account" :back="route('admin.claims.index')" back-label="Back to account requests" />
    <x-admin.feedback />
    <section class="workspace-card admin-record-panel claim-review account-link">
        <h2>4. Review and confirm</h2>
        <dl class="membership-facts">
            @foreach ($summary as $label => $value)
                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
        <p class="workspace-notice">Linking will preserve the member’s previous records and connect their existing account to the new membership. Any separate account suspension will remain in effect.</p>
        <form method="post" action="{{ route('admin.claims.return') }}">
            @csrf
            <input name="token" type="hidden" value="{{ $token }}">
            <label class="claim-option"><input type="checkbox" name="identity_checked" required> I verified the member’s identity against both membership records.</label>
            <label class="claim-option"><input type="checkbox" name="ownership_checked" required> I independently verified ownership of the existing account.</label>
            <div class="admin-field">
                <label for="link-reason">Reason for assistance</label>
                <textarea id="link-reason" name="reason" rows="2" required maxlength="500" aria-describedby="reason-help"></textarea>
                <p id="reason-help">Omit tracking numbers, contact details and document numbers.</p>
            </div>
            <div class="admin-record-actions">
                <button type="submit" class="workspace-button">Link Membership</button>
                <a href="{{ route('admin.claims.index') }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection
