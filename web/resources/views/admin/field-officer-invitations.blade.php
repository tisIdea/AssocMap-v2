@extends('layouts.admin')

@section('title', 'Field Officer invitations')

@section('content')
    <x-admin.page-header title="Field Officer invitations" description="Invite an officer to create an account and track the invitation." />
    <x-admin.feedback heading="The invitation could not be updated." />

    <div class="admin-record-sections">
        <section class="workspace-card admin-record-panel" aria-labelledby="invite-heading">
            <div class="admin-record-panel-heading"><h2 id="invite-heading">Invite a Field Officer</h2></div>
            <form class="admin-inline-form" method="POST" action="{{ route('admin.invitations.store') }}">
                @csrf
                <x-admin.project-field name="email" label="Officer email" type="email" maxlength="255" required />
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
                                    <button class="workspace-button workspace-button-secondary" type="submit">Revoke<span class="workspace-sr-only"> invitation to {{ $invitation->email }}</span></button>
                                </form>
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
