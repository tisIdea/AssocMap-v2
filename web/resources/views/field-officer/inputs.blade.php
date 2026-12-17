@extends('layouts.field-officer')
@use('App\Services\StockingMaterial')

@section('title', 'Project Inputs')

@section('content')
    <p><a href="{{ route('field-officer.projects.show', $project) }}">Back to {{ $project->project_name }}</a></p>
    <h1>Project Inputs</h1>
    <nav aria-label="Project records" class="flex flex-wrap gap-4">
        <a href="{{ route('projects.inputs', $project) }}">Delivery batches</a>
        <a href="{{ route('projects.site-readiness', $project) }}">Site Progress</a>
        <a href="{{ route('field-officer.projects.schedule', ['project' => $project, 'type' => 'trainings']) }}">Training</a>
    </nav>
    <x-admin.feedback />

    @if ($selected)
        <section class="workspace-card admin-record-panel" aria-labelledby="selected-input">
            <h2 id="selected-input">{{ StockingMaterial::deliveryLabel($selected->item) }}</h2>
            @include('projects.input-progress', ['record' => $selected])
            @if ($selected->input_batch_id || $selected->batch_count)
                <p><a href="{{ route('projects.inputs', ['project' => $project, 'batch' => $selected->input_batch_id]) }}">Open delivery batches</a></p>
            @endif
            @include('projects.input-receipts', ['showProof' => true, 'canEditReceipts' => $project->acceptsMonitoring() && ! $selected->input_batch_id && ! $selected->batch_count])
            @if ($submissions->isNotEmpty())
                <h3>Receipts awaiting confirmation</h3>
                <ul>
                    @foreach ($submissions as $pending)
                        <li><a href="{{ route('field-officer.projects.schedule', ['project' => $project, 'activity' => $selected->id, 'submission' => $pending->id]) }}#receipt-form">
                            {{ $pending->receiver_name }} &middot; {{ Illuminate\Support\Carbon::parse($pending->submitted_at)->tz('Asia/Manila')->format('M j, Y g:i A') }}
                        </a></li>
                    @endforeach
                </ul>
            @endif
        </section>
        @if ($project->acceptsMonitoring() && ! $selected->input_batch_id && ! $selected->batch_count)
            @if ($editReceipt || $submission)
                @include('field-officer.receipt-form')
            @endif
            @if ($selected->status === 'scheduled')
                @include('field-officer.delivery-deferral')
            @endif
            @if ($receipts->isEmpty() && $submissions->isEmpty() && $selected->status !== 'completed' && $selected->deferred_reason === null)
                <details class="workspace-card admin-record-panel">
                    <summary>{{ $selected->scheduled_on ? 'Edit scheduled input' : 'Schedule this input' }}</summary>
                    @include('field-officer.input-plan-form')
                </details>
            @endif
            @if (! $selected->is_input_plan && $selected->status === 'completed' && $selected->stock_type === null)
                <details class="workspace-card admin-record-panel">
                    <summary>Classify a historical stocking delivery</summary>
                    @include('field-officer.historical-stocking-form')
                </details>
            @endif
        @endif
    @elseif ($project->acceptsMonitoring())
        <section class="workspace-card admin-record-panel">
            <h2>Add an approved input</h2>
            @include('field-officer.input-plan-form')
        </section>
    @endif

    <section class="workspace-card admin-record-panel">
        <h2>Approved inputs</h2>
        <ul class="admin-record-list">
            @forelse ($records as $record)
                <li class="admin-record-row">
                    <div>
                        <strong><a href="{{ route('field-officer.projects.schedule', ['project' => $project, 'activity' => $record->id]) }}">{{ StockingMaterial::deliveryLabel($record->item) }}</a></strong>
                        @include('projects.input-progress')
                        @if ($record->pending_submission_count)
                            <p>{{ $record->pending_submission_count }} awaiting confirmation</p>
                        @endif
                    </div>
                </li>
            @empty
                <li>No project inputs recorded.</li>
            @endforelse
        </ul>
        <x-admin.record-pagination :records="$records" label="Project input pages" />
    </section>
@endsection
