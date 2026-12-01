@extends('layouts.admin')
@section('title', 'Field Officer invitations')
@section('content')
    <h1>Field Officer invitations</h1>
    @if (session('status')) <p class="workspace-notice" role="status">{{ session('status') }}</p> @endif
    @foreach ($errors->all() as $error) <p class="error" role="alert">{{ $error }}</p> @endforeach
    <form class="workspace-card workspace-form-card" method="POST" action="{{ route('admin.invitations.store') }}">
        @csrf
        <label for="email">Field Officer email</label>
        <input id="email" name="email" type="email" maxlength="255" required>
        <button class="workspace-button" type="submit">Send invitation</button>
    </form>
    <section class="workspace-card admin-record-panel" aria-label="Pending invitations">
        <h2>Pending invitations</h2>
        @forelse ($invitations as $invitation)
            <div class="admin-record-row">
                <div><strong>{{ $invitation->email }}</strong><br>{{ \Illuminate\Support\Carbon::parse($invitation->expires_at)->isPast() ? 'Expired' : 'Expires '.\Illuminate\Support\Carbon::parse($invitation->expires_at)->timezone('Asia/Manila')->format('M j, Y g:i a') }}</div>
                <div class="admin-record-actions">
                    <form method="POST" action="{{ route('admin.invitations.resend', $invitation->id) }}">@csrf<button class="workspace-button" type="submit">Resend</button></form>
                    <form method="POST" action="{{ route('admin.invitations.revoke', $invitation->id) }}">@csrf @method('DELETE')<button class="workspace-button" type="submit">Revoke</button></form>
                </div>
            </div>
        @empty
            <p>No pending invitations.</p>
        @endforelse
        <x-admin.record-pagination :records="$invitations" label="Invitation pages" />
    </section>
@endsection
