@extends('layouts.admin')
@section('title', 'Commodity harvest windows')
@section('content')
    <p><a href="{{ route('admin.projects.index') }}">Back to Projects</a></p>
    <h1>Commodity harvest windows</h1>
    <p>Enter both offsets in calendar days after stocking. Each new cycle records the window in effect when its delivery is confirmed.</p>
    <x-admin.feedback />
    @forelse ($commodities as $commodity)
        <form method="POST" action="{{ route('admin.commodities.harvest-window', $commodity) }}" class="workspace-card admin-record-panel">
            @csrf
            @method('PUT')
            <h2>{{ $commodity->name }}</h2>
            <label class="block" for="start-{{ $commodity->id }}">First day</label>
            <input id="start-{{ $commodity->id }}" name="harvest_start_days" type="number" min="0" max="36500" value="{{ $commodity->harvest_start_days }}">
            <label class="block" for="end-{{ $commodity->id }}">Last day</label>
            <input id="end-{{ $commodity->id }}" name="harvest_end_days" type="number" min="0" max="36500" value="{{ $commodity->harvest_end_days }}">
            <button class="workspace-button">Save window for {{ $commodity->name }}</button>
        </form>
    @empty
        <p>No commodities have been seeded.</p>
    @endforelse
@endsection
