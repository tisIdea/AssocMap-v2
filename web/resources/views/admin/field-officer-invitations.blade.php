@extends('layouts.admin')

@section('title', 'Staff invitations')

@section('content')
    <x-admin.page-header title="Staff invitations" description="Invite a Field Officer or System Administrator and track their invitation." />
    <x-admin.feedback heading="The invitation could not be updated." />

    <div class="admin-record-sections">
        <section class="workspace-card admin-record-panel" aria-labelledby="invite-heading">
            <div class="admin-record-panel-heading"><h2 id="invite-heading">Invite a staff member</h2></div>
            <form class="admin-stacked-form" method="POST" action="{{ route('admin.invitations.store') }}">
                @csrf
                <x-admin.project-field name="email" label="Staff email" type="email" maxlength="255" required />
                <x-admin.project-field name="role" label="Staff role" type="select" required help="System Administrators can manage users and invite other administrators.">
                    <option value="">Choose a staff role</option>
                    <option value="field_officer" @selected(old('role') === 'field_officer')>Field Officer</option>
                    <option value="admin" @selected(old('role') === 'admin')>System Administrator</option>
                </x-admin.project-field>
                <button class="workspace-button" type="submit">Send invitation</button>
            </form>
        </section>

        <section class="workspace-card admin-record-panel" aria-labelledby="invitations-heading">
            <div class="admin-record-panel-heading">
                <h2 id="invitations-heading">Invitations</h2>
                <p>{{ number_format($invitations->total()) }} {{ Str::plural('invitation', $invitations->total()) }}</p>
            </div>
            <form class="admin-inline-form" method="GET" action="{{ route('admin.invitations.index') }}">
                <div class="admin-field">
                    <label for="state">Invitation state</label>
                    <select name="state" id="state">
                        <option value="">All states</option>
                        @foreach (['pending' => 'Pending', 'expired' => 'Expired', 'accepted' => 'Accepted', 'revoked' => 'Revoked'] as $value => $label)
                            <option value="{{ $value }}" @selected($state === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="workspace-button workspace-button-secondary" type="submit">Apply filter</button>
            </form>
            <ul class="admin-record-list admin-monitoring-list" role="list">
                @forelse ($invitations as $invitation)
                    @php
                        $expiry = Illuminate\Support\Carbon::parse($invitation->expires_at)->timezone('Asia/Manila');
                        $status = match (true) {
                            $invitation->accepted_at !== null => 'Accepted',
                            $invitation->revoked_at !== null => 'Revoked',
                            $expiry->isPast() => 'Expired',
                            default => 'Pending',
                        };
                    @endphp
                    <li class="admin-record-row">
                        <div>
                            <strong>{{ $invitation->email }}</strong>
                            <p class="admin-record-note">{{ $invitation->staff_role === 'admin' ? 'System Administrator' : 'Field Officer' }}</p>
                            @if ($status === 'Pending')
                                <p class="admin-record-note">Expires <time datetime="{{ $expiry->toIso8601String() }}">{{ $expiry->format('M j, Y g:i a') }}</time> PHT</p>
                            @endif
                        </div>
                        <div class="admin-record-actions">
                            <x-admin.status :active="$status === 'Accepted'">{{ $status }}</x-admin.status>
                            @if (in_array($status, ['Pending', 'Expired'], true))
                                <form method="POST" action="{{ route('admin.invitations.resend', $invitation->id) }}">
                                    @csrf
                                    <button class="workspace-button workspace-button-secondary" type="submit">Resend<span class="workspace-sr-only"> invitation to {{ $invitation->email }}</span></button>
                                </form>
                                <form method="POST" action="{{ route('admin.invitations.revoke', $invitation->id) }}">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="revision" value="{{ $invitation->revision }}">
                                    <label>Cancellation reason<input class="block w-full rounded border p-2" name="reason" maxlength="500" required></label>
                                    <button class="workspace-button workspace-button-secondary" type="submit">Revoke<span class="workspace-sr-only"> invitation to {{ $invitation->email }}</span></button>
                                </form>
                                <details class="min-w-0">
                                    <summary class="cursor-pointer text-blue-800 underline">Correct address</summary>
                                    <form method="post" action="{{ route('admin.invitations.correct',$invitation->id) }}" class="admin-project-form">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="revision" value="{{ $invitation->revision }}">
                                        <label>Replacement email<input class="block w-full rounded border p-2" name="email" type="email" required></label>
                                        <label>Reason<input class="block w-full rounded border p-2" name="reason" maxlength="500" required></label>
                                        <button class="workspace-button">Replace invitation</button>
                                    </form>
                                </details>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="admin-record-empty">{{ $state ? 'No invitations match this state.' : 'No invitations have been sent.' }}</li>
                @endforelse
            </ul>
            <x-admin.record-pagination :records="$invitations" label="Invitation pages" />
        </section>
    </div>
@endsection
