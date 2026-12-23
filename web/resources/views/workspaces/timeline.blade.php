@extends('layouts.'.$workspace)

@section('title', 'Timeline')

@section('content')
    <h1>Timeline</h1>
    <section class="workspace-card admin-record-panel" aria-label="Project timeline">
        @if ($rows->isEmpty())
            <p>No project activities have been recorded.</p>
        @else
            <ol class="admin-record-list">
                @foreach ($rows as $event)
                    <li class="admin-record-row">
                        <div>
                            <p class="admin-record-note"><time datetime="{{ $event->activity_date }}">{{ Illuminate\Support\Carbon::parse($event->activity_date)->format('M j, Y') }}</time></p>
                            @if ($event->kind === 'trainings')
                                <a href="{{ route($workspace.'.workspace.schedules', ['type' => 'trainings', 'date' => $event->activity_date, 'training' => $event->id]) }}"><strong>{{ $event->title }}</strong></a>
                            @else
                                <strong>{{ $event->title }}</strong>
                            @endif
                            <p>{{ match ($event->kind) {
                                'deliveries' => 'Receipt confirmed',
                                'trainings' => 'Training · '.\App\Services\ProjectTrainingRecords::label($event->status, $event->activity_date),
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
