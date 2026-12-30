@extends('layouts.'.$workspace)

@section('title', 'Timeline')

@section('content')
    @php
        $member = $workspace === 'member';
        $index = route($workspace.'.workspace.timeline');
        $scope = match ($workspace) {
            'admin' => 'All Associations',
            'field-officer' => 'Assigned Associations',
            default => $associations->first() ?? 'Your Association',
        };
        $description = match ($workspace) {
            'admin' => 'Track project activities and milestones across all associations.',
            'field-officer' => 'Track project activities and milestones across your assigned associations.',
            default => "View your association's project activities and milestones.",
        };
        $activeFilters = count(\Illuminate\Support\Arr::except($filters, 'q'));
        $icons = ['deliveries' => 'package', 'trainings' => 'graduation-cap', 'cycle' => 'refresh-cw', 'harvest' => 'fish'];
    @endphp
    <div class="timeline">
        <header>
            <div class="timeline-heading"><h1>Timeline</h1><span>{{ $scope }}</span></div>
            <p>{{ $description }}</p>
        </header>
        <x-admin.feedback />
        <form class="timeline-filters" method="get" action="{{ $index }}" role="search" aria-label="Filter timeline">
            <label class="timeline-search">
                <x-icon name="search" />
                <input aria-label="Search project or activity" type="search" name="q" maxlength="100"
                    value="{{ $filters['q'] ?? '' }}" placeholder="Search project or activity">
            </label>
            <button type="button" hidden aria-controls="timeline-options" aria-expanded="false">
                <x-icon name="filter" /> Filters @if ($activeFilters) ({{ $activeFilters }}) @endif
            </button>
            <div id="timeline-options">
                @if (! $member && $associations->count() > 1)
                    <select name="association" aria-label="Association">
                        <option value="">{{ $workspace === 'field-officer' ? 'All Assigned Associations ('.$associations->count().')' : 'All Associations' }}</option>
                        @foreach ($associations as $id => $name)
                            <option value="{{ $id }}" @selected(($filters['association'] ?? null) === $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                @endif
                <select name="project" aria-label="Project">
                    <option value="">All Projects</option>
                    @foreach ($projects as $project)
                        <option value="{{ $project->id }}" @selected(($filters['project'] ?? null) === $project->id)>{{ $project->project_name }}</option>
                    @endforeach
                </select>
                <select name="type" aria-label="Activity type">
                    <option value="">{{ $member ? 'All Permitted Types' : 'All Activity Types' }}</option>
                    @foreach ($types as $kind => $label)
                        <option value="{{ $kind }}" @selected(($filters['type'] ?? null) === $kind)>{{ $label }}</option>
                    @endforeach
                </select>
                <div class="timeline-dates">
                    <input type="date" name="from" aria-label="From date" value="{{ $filters['from'] ?? '' }}">
                    <span>to</span>
                    <input type="date" name="to" aria-label="To date" value="{{ $filters['to'] ?? '' }}">
                </div>
                <button type="submit">Apply</button>
                <a href="{{ $index }}">Clear filters</a>
            </div>
        </form>
        <section class="timeline-feed" aria-label="Project timeline">
            @forelse ($rows->getCollection()->groupBy('activity_date') as $day => $activities)
                @php
                    $date = \Carbon\CarbonImmutable::parse($day, 'Asia/Manila');
                @endphp
                <h2><time datetime="{{ $day }}" title="{{ $date->format('M j, Y') }}">{{ $date->format('F j, Y') }}</time></h2>
                <ol>
                    @foreach ($activities as $event)
                        @php
                            $training = $event->kind === 'trainings';
                            $status = match ($event->kind) {
                                'trainings' => \App\Services\ProjectTrainingRecords::label($event->status, $day),
                                'deliveries' => 'Receipt confirmed',
                                default => 'Production milestone',
                            };
                        @endphp
                        <li class="timeline-{{ $event->kind }}">
                            <span class="timeline-icon"><x-icon :name="$icons[$event->kind]" /></span>
                            <div>
                                <div class="timeline-title">
                                    <strong>{{ $event->title }}</strong>
                                    <span>{{ $types[$event->kind] }}</span>
                                    <span class="timeline-state" data-state="{{ $event->status }}">{{ $status }}</span>
                                </div>
                                <p>
                                    @if (! $member || $associations->count() > 1)
                                        <b>{{ $event->association_name }}</b> &middot;
                                    @endif
                                    {{ $event->project_name }}
                                    @if ($training)
                                        <a class="workspace-button workspace-button-secondary" aria-label="View training: {{ $event->title }}. Training · {{ $status }}"
                                            href="{{ route($workspace.'.workspace.schedules', ['type' => 'trainings', 'date' => $day, 'training' => $event->id]) }}">View Training</a>
                                    @endif
                                </p>
                            </div>
                            @if ($event->quantity !== null)
                                <strong class="timeline-quantity">{{ $event->quantity }} {{ $event->unit }}</strong>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @empty
                <p>{{ $filters ? 'No activities match your filters.' : 'No project activities have been recorded.' }}</p>
            @endforelse
            @if ($rows->total())
                <footer>
                    <span>Showing {{ $rows->firstItem() ?? 0 }}&ndash;{{ $rows->lastItem() ?? 0 }} of {{ $rows->total() }} activities &middot; {{ $rows->perPage() }} per page</span>
                    <x-admin.record-pagination :records="$rows" label="Timeline pages" />
                </footer>
            @endif
        </section>
    </div>
@endsection
