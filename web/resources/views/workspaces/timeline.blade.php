@extends('layouts.'.$workspace)

@section('title', 'Timeline')

@section('content')
    <h1>Timeline</h1>
    <section class="workspace-card admin-record-panel" aria-label="Recorded project history">
        @if ($rows->isEmpty())
            <p>No completed project activities have been recorded.</p>
        @else
            <ol class="admin-record-list">
                @foreach ($rows as $event)
                    <li class="admin-record-row">
                        <div>
                            <p class="admin-record-note"><time datetime="{{ $event->activity_date }}">{{ Illuminate\Support\Carbon::parse($event->activity_date)->format('M j, Y') }}</time></p>
                            <strong>{{ $event->title }}</strong>
                            <p>{{ match ($event->kind) {
                                'deliveries' => 'Receipt confirmed',
                                'trainings' => 'Training completed',
                                default => 'Production milestone',
                            } }} @if ($event->quantity !== null) &middot; {{ $event->quantity }} {{ $event->unit }} @endif</p>
                            <p class="admin-record-note">{{ $event->project_name }} &middot; {{ $event->association_name }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
        <x-admin.record-pagination :records="$rows" label="Timeline pages" />
    </section>
@endsection
