@extends('layouts.'.$workspace)

@section('title', $workspace === 'field-officer' ? 'Schedule' : 'Schedules')

@section('content')
    @php
        $calendarRoute = $workspace.'.workspace.schedules';
        $calendarParams = ['view' => $view, 'date' => $date->toDateString()] + $filters;
        $eligible = $projects->whereIn('implementation_status', [\App\Models\ProjectStatus::NotStarted->value, \App\Models\ProjectStatus::Ongoing->value]);
        $canCreate = $write && ($project ? $eligible->contains('id', $project->id) : $eligible->isNotEmpty());
    @endphp
    @vite('resources/js/training-schedule.js')
    <div class="schedule-workspace">
    <div class="training-heading">
        <div><h1>@yield('title')</h1><p>Activities in Philippine Time (PHT)</p></div>
        @if ($manageMeetings)<a class="workspace-button" href="{{ $manageMeetings }}">Manage meetings</a>@endif
        @if ($canCreate)<button type="button" class="workspace-button" data-training-open="training-create" disabled>Schedule training</button>@endif
    </div>
    <form method="GET" action="{{ route($calendarRoute) }}" class="workspace-card training-filters" data-training-filters>
        <input type="hidden" name="view" value="{{ $view }}"><input type="hidden" name="date" value="{{ $date->toDateString() }}">
        <label>Event type
            <select name="type">
                @foreach (['all' => 'All activities'] + $types as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['type'] ?? 'all') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        @if ($workspace !== 'member')
            <label>Association
                <select name="association">
                    <option value="">All authorized associations</option>
                    @foreach ($associations as $association)
                        <option value="{{ $association->id }}" @selected(($filters['association'] ?? null) === $association->id)>{{ $association->name }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        <label>Project
            <select name="project">
                <option value="">All projects</option>
                @foreach ($projects as $option)
                    <option value="{{ $option->id }}" @selected($project?->id === $option->id)>{{ $option->project_name }}</option>
                @endforeach
            </select>
        </label>
        <button class="workspace-button" type="submit">Apply filters</button>
    </form>
    @if ($workspace !== 'member' && $project?->workflow_status === \App\Models\ProjectStatus::Suspended)
        <p class="training-notice">{{ \App\Services\Project\TrainingSchedule::SUSPENDED }}</p>
    @elseif ($workspace !== 'member' && $project?->workflow_status === \App\Models\ProjectStatus::Completed)
        <p class="training-notice">Training on a completed project is read-only.</p>
    @endif
    <div class="training-calendar-layout @if($detail) training-calendar-with-detail @endif">
    <section class="workspace-card schedule-calendar" aria-labelledby="calendar-period">
        <header class="schedule-toolbar">
            <h2 id="calendar-period">{{ $heading }}</h2>
            <nav class="schedule-controls" aria-label="Calendar date">
                <a href="{{ route($calendarRoute, ['date' => $previous->toDateString()] + $calendarParams) }}">Previous</a>
                <a href="{{ route($calendarRoute, ['view' => $view] + $filters) }}">Today</a>
                <a href="{{ route($calendarRoute, ['date' => $next->toDateString()] + $calendarParams) }}">Next</a>
            </nav>
            <nav class="schedule-controls" aria-label="Calendar view">
                @foreach (['month' => 'Month', 'week' => 'Week'] as $mode => $label)
                    <a href="{{ route($calendarRoute, ['view' => $mode] + $calendarParams) }}"
                        @if ($view === $mode) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        </header>
        <ul class="schedule-legend" aria-label="Activity types">
            @foreach ($types as $kind => $label)
                <li data-kind="{{ $kind }}">{{ $label }}</li>
            @endforeach
        </ul>
        @if ($events->isEmpty())
            <p>{{ ($filters['type'] ?? null) === 'deliveries' ? 'No deliveries were received in this period.' : 'No activities in this period.' }}</p>
        @endif
        <div class="schedule-weekdays" aria-hidden="true">
            @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                <span>{{ $weekday }}</span>
            @endforeach
        </div>
        <ol class="schedule-days schedule-{{ $view }}" role="list" aria-label="{{ ucfirst($view) }} calendar">
            @foreach ($days as $day)
                @php($dayEvents = $events->get($day->toDateString(), collect()))
                <li data-calendar-date="{{ $day->toDateString() }}" class="schedule-day @if($dayEvents->isEmpty() && ! $day->isSameDay($today)) schedule-day-empty @endif @if($view === 'month' && ! $day->isSameMonth($date)) schedule-day-adjacent @endif @if(($detail?->activity_date ?? $date->toDateString()) === $day->toDateString()) schedule-day-selected @endif">
                    @if ($view === 'week' || $day->isSameMonth($date))
                        <button class="schedule-date schedule-day-trigger" type="button" data-schedule-day-open="{{ $day->toDateString() }}"
                            aria-haspopup="dialog" aria-controls="schedule-day-drawer" @if($day->isSameDay($today)) aria-current="date" @endif
                            aria-label="{{ $day->format('F j, Y') }}: {{ $dayEvents->count() }} {{ Str::plural('activity', $dayEvents->count()) }}" disabled>
                            <span class="schedule-date-short" aria-hidden="true">{{ $day->day }}</span>
                            <span class="schedule-date-full">{{ $day->format('D, M j, Y') }}</span>
                        </button>
                    @else
                        <time class="schedule-date" datetime="{{ $day->toDateString() }}" @if($day->isSameDay($today)) aria-current="date" @endif>
                            <span class="schedule-date-short" aria-hidden="true">{{ $day->day }}</span>
                            <span class="schedule-date-full">{{ $day->format('D, M j, Y') }}</span>
                        </time>
                    @endif
                    @if ($dayEvents->isNotEmpty())
                        <ul class="schedule-events" aria-label="Activities on {{ $day->format('F j') }}">
                            @foreach ($dayEvents->take(2) as $event)
                                <li>@include('workspaces.schedule-event')</li>
                            @endforeach
                        </ul>
                        @if ($dayEvents->count() > 2)
                            <button class="schedule-day-more" type="button" data-schedule-day-open="{{ $day->toDateString() }}"
                                aria-haspopup="dialog" aria-controls="schedule-day-drawer" disabled>+{{ $dayEvents->count() - 2 }} more<span class="sr-only"> on {{ $day->format('F j') }}</span></button>
                        @endif
                    @endif
                </li>
            @endforeach
        </ol>
    </section>
    @if ($detail)
        @include('workspaces.training-detail')
    @endif
    </div>
    @include('workspaces.training-agenda')
    @include('workspaces.schedule-day-drawer')
    @if ($canCreate)
        @include('workspaces.training-create')
    @endif
    </div>
@endsection
