@extends('layouts.member')
@section('title', $membership->association->name)
@section('content')
    <p><a href="{{ route('member.index') }}">Back to my memberships</a></p>
    <h1>{{ $membership->association->name }}</h1>
    <section class="workspace-card admin-record-panel">
        <h2>Current positions</h2>
        @forelse ($positions as $position)
            <p>{{ str($position)->replace('_', ' ')->title() }}</p>
        @empty
            <p>Member</p>
        @endforelse
    </section>
@endsection
