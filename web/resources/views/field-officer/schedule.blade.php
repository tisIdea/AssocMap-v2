@extends('layouts.field-officer')
@section('title', 'Project schedule')
@section('content')
    <p><a href="{{ route('field-officer.projects.show', $project) }}">Back to {{ $project->project_name }}</a></p>
    <h1>Project schedule</h1>
    <x-admin.feedback />
    <nav aria-label="Project activity type" class="flex flex-wrap gap-4">
        <a href="{{ route('field-officer.projects.schedule', $project) }}" @if ($type === 'deliveries') aria-current="page" @endif>Deliveries</a>
        <a href="{{ route('field-officer.projects.schedule', ['project' => $project, 'type' => 'trainings']) }}" @if ($type === 'trainings') aria-current="page" @endif>Trainings</a>
    </nav>

    @php
        $delivery = $type === 'deliveries';
        $actual = $delivery ? 'delivered_on' : 'held_on';
        $routePrefix = 'field-officer.projects.'.$type;
    @endphp
    @if ($project->acceptsMonitoring())
        <form method="POST" action="{{ $selected ? route($routePrefix.'.update', [$project, $selected->id]) : route($routePrefix.'.store', $project) }}"
              class="workspace-card admin-record-panel admin-project-form">
            @csrf
            @if ($selected) @method('PUT') @elseif ($delivery)
                <input type="hidden" name="receipt_key" value="{{ old('receipt_key', (string) \Illuminate\Support\Str::uuid()) }}">
            @endif
            <h2>{{ $selected ? 'Update' : 'Record' }} {{ $delivery ? 'delivery' : 'training' }}</h2>
            @if ($delivery)
                <x-admin.project-field name="item" label="Item" :value="$selected?->item" maxlength="150" required />
                <x-admin.project-field name="quantity" label="Quantity" type="number" :value="$selected?->quantity" min="0.01" step="0.01" required />
                <x-admin.project-field name="unit" label="Unit" :value="$selected?->unit" maxlength="50" required />
                <x-admin.project-field name="stock_type" label="Stocking material" type="select">
                    <option value="">Other delivery</option>
                    <option value="fingerlings" @selected(old('stock_type', $selected?->stock_type) === 'fingerlings')>Fingerlings</option>
                    <option value="seaweed_seedlings" @selected(old('stock_type', $selected?->stock_type) === 'seaweed_seedlings')>Seaweed seedlings</option>
                </x-admin.project-field>
            @else
                <x-admin.project-field name="title" label="Training title" :value="$selected?->title" maxlength="150" required />
            @endif

            <x-admin.project-field name="status" label="Activity status" type="select" required>
                @foreach (['scheduled', 'completed', 'cancelled'] as $status)
                    <option value="{{ $status }}" @selected(old('status', $selected?->status ?? 'scheduled') === $status)>{{ ucfirst($status) }}</option>
                @endforeach
            </x-admin.project-field>
            <x-admin.project-field name="scheduled_on" label="Scheduled date" type="date" :value="$selected?->scheduled_on" />
            <x-admin.project-field :name="$actual" label="Actual date (when completed)" type="date" :value="$selected?->{$actual}" />
            <x-admin.project-field name="location" label="Location" :value="$selected?->location" maxlength="255" />
            <x-admin.project-field name="is_required" label="Required for project closure" type="select" required>
                <option value="1" @selected((bool) old('is_required', $selected?->is_required ?? true))>Yes</option>
                <option value="0" @selected(! old('is_required', $selected?->is_required ?? true))>No</option>
            </x-admin.project-field>
            <button class="workspace-button">Save {{ $delivery ? 'delivery' : 'training' }}</button>
        </form>
    @endif
    <section class="workspace-card admin-record-panel">
        <h2>{{ ucfirst($type) }}</h2>
        <ul>
            @forelse ($records as $record)
                <li>
                    {{ $record->{$actual} ?? $record->scheduled_on }} &middot; {{ $delivery ? $record->item : $record->title }} &middot; {{ ucfirst($record->status) }}
                    @if ($project->acceptsMonitoring())
                        <a href="{{ route('field-officer.projects.schedule', ['project' => $project, 'type' => $type, 'activity' => $record->id]) }}">Edit {{ $delivery ? $record->item : $record->title }}</a>
                    @endif
                </li>
            @empty
                <li>No {{ $type }} recorded.</li>
            @endforelse
        </ul>
        <x-admin.record-pagination :records="$records" label="Schedule pages" />
    </section>
@endsection
