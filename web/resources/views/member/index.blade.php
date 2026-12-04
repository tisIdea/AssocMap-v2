@extends('layouts.member')
@section('title', 'My memberships')
@section('content')
    <h1>My memberships</h1>
    @if (session('status')) <p class="workspace-notice" role="status">{{ session('status') }}</p> @endif
    @if ($memberships->isNotEmpty())
        <div class="workspace-card admin-record-panel">
            @foreach ($memberships as $membership)
                <p><a href="{{ route('member.associations.show', $membership->association_id) }}">{{ $membership->association->name }}</a></p>
            @endforeach
        </div>
    @endif
@endsection
