@extends('layouts.admin')

@section('title', $association->name)

@section('content')
    <x-admin.page-header :title="$association->name" :back="route('admin.associations.index')" back-label="Back to associations">
        <a class="workspace-button" href="{{ route('admin.projects.create', ['association' => $association->id]) }}">Register project</a>
    </x-admin.page-header>

    <div class="admin-record-sections">
        <section class="workspace-card admin-record-panel" aria-labelledby="association-details-heading">
            <div class="admin-record-panel-heading">
                <h2 id="association-details-heading">Association details</h2>
                @if ($association->established_on)<p>Established {{ $association->established_on->format('M j, Y') }}</p>@endif
            </div>
            @include('admin.associations.register-details')
            <form method="POST" action="{{ route('admin.associations.description.update', $association) }}" class="mt-6">
                @csrf
                @method('PATCH')
                <label for="association-description" class="block text-sm font-semibold">Public association description</label>
                <p class="mt-1 text-sm">This description will be visible to prospective applicants.</p>
                <textarea id="association-description" name="description" maxlength="2000" rows="4" class="mt-2 block w-full rounded-lg border border-slate-300 p-3" @error('description') aria-invalid="true" aria-describedby="association-description-error" @enderror>{{ old('description', $association->description) }}</textarea>
                @error('description')<p id="association-description-error" role="alert">{{ $message }}</p>@enderror
                <button type="submit" class="workspace-button mt-3">Save description</button>
            </form>
            <div class="admin-record-actions admin-record-panel-actions">
                <a class="workspace-button" href="{{ route('admin.associations.members.index', $association) }}"><x-workspace-icon name="members" /> View roster and edit members</a>
                <a href="{{ route('admin.associations.president.edit', $association) }}">Appoint an officer</a>
                <a href="{{ route('member.meetings', $association) }}">View meeting attendance</a>
            </div>
        </section>

        <section class="workspace-card admin-record-panel" aria-labelledby="assignments-heading">
            <div class="admin-record-panel-heading"><h2 id="assignments-heading">Field Officer assignments</h2></div>
            <ul class="admin-record-list" role="list">
                @forelse ($assignments as $assignment)
                    <li class="admin-record-row">
                        <strong>{{ $assignment->officer->first_name }} {{ $assignment->officer->last_name }}</strong>
                        <dl class="admin-record-facts">
                            <div><dt>Starts</dt><dd>{{ $assignment->starts_on->format('M j, Y') }}</dd></div>
                            <div><dt>Ends before</dt><dd>{{ $assignment->ends_on?->format('M j, Y') ?? 'Open-ended' }}</dd></div>
                            @if ($assignment->id === $association->currentFieldAssignment?->id)
                                <div><dt>Status</dt><dd><x-admin.status active>Current</x-admin.status></dd></div>
                            @endif
                        </dl>
                    </li>
                @empty
                    <li class="admin-record-empty">No Field Officer assignments recorded.</li>
                @endforelse
            </ul>
            <x-admin.record-pagination :records="$assignments" label="Assignment pages" />
        </section>

        <section class="workspace-card admin-record-panel" aria-labelledby="applications-heading">
            <div class="admin-record-panel-heading">
                <h2 id="applications-heading">New membership applications</h2>
                @php($applicationsOpen = app(\App\Services\MembershipIntake::class)->isOpen($association))
                <x-admin.status :active="$applicationsOpen">{{ $applicationsOpen ? 'Accepting applications' : 'Closed to applications' }}</x-admin.status>
            </div>
            <dl class="admin-record-facts">
                @foreach (['submitted' => 'Awaiting verification', 'verified' => 'Awaiting decision', 'approved' => 'Approved', 'declined' => 'Declined'] as $status => $label)
                    <div><dt>{{ $label }}</dt><dd>{{ number_format($applications->get($status, 0)) }}</dd></div>
                @endforeach
            </dl>
            <p class="admin-record-note admin-record-panel-actions">The assigned Field Officer verifies applications. The President or Vice President makes the decision.</p>
        </section>
    </div>
@endsection
