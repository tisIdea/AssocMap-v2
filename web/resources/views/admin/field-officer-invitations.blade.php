@extends('layouts.admin')

@section('title', 'Staff invitations')
@section('admin-mobile-context', 'Staff invitations')

@section('content')
    <x-admin.page-header title="Staff invitations" description="Invite a Field Officer or System Administrator and track their invitation.">
        <a class="workspace-button workspace-button-secondary" href="{{ route('admin.workspace.users') }}">
            <x-icon name="arrow-left" width="16" height="16" /> System Users
        </a>
    </x-admin.page-header>
    <x-admin.feedback heading="The invitation could not be updated." />

    <div class="admin-record-sections staff-invitations">
        <section class="workspace-card admin-record-panel" aria-labelledby="invite-heading">
            <div class="admin-record-panel-heading">
                <h2 id="invite-heading">Invite a staff member</h2>
                <p>Invitation links expire after 48 hours.</p>
            </div>
            <form class="invitation-create" method="POST" action="{{ route('admin.invitations.store') }}">
                @csrf
                <div class="admin-field">
                    <label for="email">Staff email <span class="project-required" aria-hidden="true">*</span></label>
                    <input type="email" id="email" name="email" maxlength="255" required
                        value="{{ ! old('invitation_id') && is_string(old('email')) ? old('email') : '' }}"
                        @if (! old('invitation_id') && $errors->has('email')) aria-invalid="true" aria-describedby="email-error" @endif>
                    @unless (old('invitation_id'))
                        @error('email')<p class="error" id="email-error">{{ $message }}</p>@enderror
                    @endunless
                </div>
                <x-admin.project-field name="role" label="Staff role" type="select" required
                    :aria-describedby="$errors->has('role') ? 'role-help role-error' : 'role-help'">
                    <option value="">Choose a staff role</option>
                    <option value="field_officer" @selected(old('role') === 'field_officer')>Field Officer</option>
                    <option value="admin" @selected(old('role') === 'admin')>System Administrator</option>
                </x-admin.project-field>
                <button class="workspace-button" type="submit">Send invitation</button>
                <p class="admin-record-note" id="role-help">System Administrators can manage users and invite other administrators.</p>
            </form>
        </section>

        <section class="workspace-card admin-record-panel" aria-labelledby="invitations-heading">
            <div class="admin-record-panel-heading">
                <h2 id="invitations-heading">Invitations</h2>
                <p>{{ number_format($invitations->total()) }} {{ Str::plural('invitation', $invitations->total()) }}</p>
            </div>
            @php
                $states = ['' => 'All states', 'pending' => 'Pending', 'expired' => 'Expired', 'accepted' => 'Accepted', 'revoked' => 'Revoked'];
                $filter = is_string($state) && isset($states[$state]) ? $state : '';
            @endphp
            <nav class="admin-record-tabs" aria-label="Invitation state">
                @foreach ($states as $value => $label)
                    <a href="{{ route('admin.invitations.index', $value ? ['state' => $value] : []) }}"
                        @if ($filter === $value) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <ul class="admin-record-list" role="list">
                @forelse ($invitations as $invitation)
                    @php
                        $expiry = Illuminate\Support\Carbon::parse($invitation->expires_at)->timezone('Asia/Manila');
                        $status = match (true) {
                            $invitation->accepted_at !== null => 'Accepted',
                            $invitation->revoked_at !== null => 'Revoked',
                            $expiry->isPast() => 'Expired',
                            default => 'Pending',
                        };
                        $editable = in_array($status, ['Pending', 'Expired'], true);
                    @endphp
                    <li class="admin-record-row">
                        <div class="invitation-recipient">
                            <strong>{{ $invitation->email }}</strong>
                            <x-admin.status :active="$status === 'Accepted'" class="invitation-{{ strtolower($status) }}">{{ $status }}</x-admin.status>
                            <p class="admin-record-note">{{ $invitation->staff_role === 'admin' ? 'System Administrator' : 'Field Officer' }}</p>
                            @if ($editable)
                                <p class="admin-record-note">{{ $status === 'Pending' ? 'Expires' : 'Expired' }}
                                    <time datetime="{{ $expiry->toIso8601String() }}">{{ $expiry->format('M j, Y g:i a') }}</time> PHT</p>
                            @endif
                        </div>
                        @if ($editable)
                            <div class="admin-record-actions">
                                <form method="POST" action="{{ route('admin.invitations.resend', $invitation->id) }}">
                                    @csrf
                                    <input type="hidden" name="invitation_id" value="{{ $invitation->id }}">
                                    <button class="workspace-button workspace-button-secondary" type="submit">Resend<span class="workspace-sr-only"> invitation to {{ $invitation->email }}</span></button>
                                </form>
                                @foreach (['correct' => 'Correct address', 'revoke' => 'Revoke'] as $action => $label)
                                    @php
                                        $correct = $action === 'correct';
                                        $method = $correct ? 'PATCH' : 'DELETE';
                                        $retry = old('invitation_id') === $invitation->id && old('_method') === $method;
                                    @endphp
                                    <details name="actions-{{ $invitation->id }}" class="invitation-{{ $action }}" @if ($retry) open @endif>
                                        <summary>{{ $label }}<span class="workspace-sr-only"> for {{ $invitation->email }}</span>
                                            <x-icon name="chevron-down" width="16" height="16" />
                                        </summary>
                                        <form method="POST" action="{{ route('admin.invitations.'.$action, $invitation->id) }}" class="admin-stacked-form">
                                            @csrf
                                            @method($method)
                                            <input type="hidden" name="invitation_id" value="{{ $invitation->id }}">
                                            <input type="hidden" name="revision" value="{{ $invitation->revision }}">
                                            @if ($correct)
                                                <p class="admin-record-note">The old link will be cancelled and a new invitation sent to the replacement email.</p>
                                                <div class="admin-field">
                                                    <label for="replacement-{{ $invitation->id }}">Replacement email</label>
                                                    <input id="replacement-{{ $invitation->id }}" name="email" type="email" maxlength="254" required
                                                        value="{{ $retry && is_string(old('email')) ? old('email') : '' }}"
                                                        @if ($retry && $errors->has('email')) aria-invalid="true" aria-describedby="replacement-error" @endif>
                                                    @if ($retry)
                                                        @error('email')<p class="error" id="replacement-error">{{ $message }}</p>@enderror
                                                    @endif
                                                </div>
                                            @endif
                                            <div class="admin-field">
                                                <label for="{{ $action }}-{{ $invitation->id }}">{{ $correct ? 'Reason for correction' : 'Cancellation reason' }}</label>
                                                <input id="{{ $action }}-{{ $invitation->id }}" name="reason" maxlength="500" required
                                                    value="{{ $retry && is_string(old('reason')) ? old('reason') : '' }}"
                                                    @if ($retry && $errors->has('reason')) aria-invalid="true" aria-describedby="reason-error" @endif>
                                                @if ($retry)
                                                    @error('reason')<p class="error" id="reason-error">{{ $message }}</p>@enderror
                                                @endif
                                            </div>
                                            <button type="submit" class="workspace-button">{{ $correct ? 'Replace invitation' : 'Revoke invitation' }}</button>
                                        </form>
                                    </details>
                                @endforeach
                            </div>
                        @endif
                    </li>
                @empty
                    <li class="admin-record-empty">{{ $filter ? 'No invitations match this state.' : 'No invitations have been sent.' }}</li>
                @endforelse
            </ul>
            <x-admin.record-pagination :records="$invitations" label="Invitation pages" />
        </section>
    </div>
@endsection
