@extends('layouts.admin')
@section('title', 'Review Membership Claim')
@section('workspace-current-route', 'admin.claims.index')
@section('content')
    <x-admin.page-header title="Review Membership Claim" :back="route('admin.claims.index', $filters)" back-label="Association Account Requests" />
    <x-admin.feedback />
    <section class="workspace-card admin-record-panel account-requests claim-review">
        <h2>{{ $claim->full_name }}</h2>
        <p>{{ $claim->association_name }}</p>
        <dl>
            <dt>Submitted email</dt><dd>{{ $claim->email }}</dd>
            <dt>Reason for review</dt><dd>{{ $claim->review_reason }}</dd>
        </dl>
        @if ($candidates->isEmpty())
            <p class="workspace-notice">No eligible, unclaimed roster entry matches this request. Approval is unavailable.</p>
            <a class="workspace-button workspace-button-secondary" href="{{ route('admin.claims.index', $filters) }}">Cancel</a>
        @else
            <form method="POST" action="{{ route('admin.claims.approve', ['claim' => $claim->id] + $filters) }}">
                @csrf
                <fieldset>
                    <legend>Select the confirmed roster entry</legend>
                    @foreach ($candidates as $member)
                        <label class="claim-option">
                            <input type="radio" name="membership_id" required value="{{ $member->id }}" @checked(old('membership_id') === $member->id)>
                            <span><strong>{{ $member->full_name }}</strong><br>{{ $member->contact_email ?? 'No roster email' }}
                                <br><small>Joined {{ $member->joined_on->format('M j, Y') }} · Record {{ substr($member->id, -8) }}</small></span>
                        </label>
                    @endforeach
                </fieldset>
                <div class="admin-field">
                    <label for="email">Confirmed email</label>
                    <input id="email" name="email" type="email" required maxlength="255" autocomplete="off" value="{{ is_string(old('email')) ? old('email') : '' }}">
                </div>
                <p>Confirm the requester’s identity and type their submitted email. The member must verify it before the membership is linked.</p>
                <div class="admin-record-actions">
                    <a class="workspace-button workspace-button-secondary" href="{{ route('admin.claims.index', $filters) }}">Cancel</a>
                    <button class="workspace-button">Approve and Send Verification</button>
                </div>
            </form>
        @endif
    </section>
@endsection
