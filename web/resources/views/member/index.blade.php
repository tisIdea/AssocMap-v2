@extends('layouts.member')
@section('title', 'My memberships')
@section('content')
    <h1>My memberships</h1>
    @if (session('status')) <p class="workspace-notice" role="status">{{ session('status') }}</p> @endif
    <p><a class="workspace-button" href="{{ route('account.signup') }}">Claim another membership</a></p>
    <div class="workspace-card admin-record-panel">
        @forelse ($memberships as $membership)
            <p><a href="{{ route('member.associations.show', $membership->association_id) }}">{{ $membership->association->name }}</a></p>
        @empty
            <p>No current memberships are linked to your account.</p>
        @endforelse
    </div>
@endsection
