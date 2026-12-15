@extends('layouts.'.$workspace)

@section('title', 'Schedules')

@section('content')
    <h1>Schedules</h1>
    <section class="workspace-card schedule-calendar" aria-labelledby="calendar-period">
        <header class="schedule-toolbar">
            <h2 id="calendar-period">{{ $heading }}</h2>
            <nav class="schedule-controls" aria-label="Calendar date">
                <a href="{{ route($workspace.'.workspace.schedules', ['view' => $view, 'date' => $previous->toDateString()]) }}">Previous</a>
                <a href="{{ route($workspace.'.workspace.schedules', ['view' => $view]) }}">Today</a>
                <a href="{{ route($workspace.'.workspace.schedules', ['view' => $view, 'date' => $next->toDateString()]) }}">Next</a>
            </nav>
            <nav class="schedule-controls" aria-label="Calendar view">
                @foreach (['month' => 'Month', 'week' => 'Week'] as $mode => $label)
                    <a href="{{ route($workspace.'.workspace.schedules', ['view' => $mode, 'date' => $date->toDateString()]) }}"
                        @if ($view === $mode) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        </header>
        @if ($events->isEmpty())
            <p>No scheduled activities in this period.</p>
        @endif
        <div class="schedule-weekdays" aria-hidden="true">
            @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                <span>{{ $weekday }}</span>
            @endforeach
        </div>
        <ol class="schedule-days schedule-{{ $view }}" role="list" aria-label="{{ ucfirst($view) }} calendar">
            @foreach ($days as $day)
                @php($dayEvents = $events->get($day->toDateString(), collect()))
                <li class="schedule-day @if($dayEvents->isEmpty() && ! $day->isSameDay($today)) schedule-day-empty @endif @if($view === 'month' && ! $day->isSameMonth($date)) schedule-day-adjacent @endif">
                    <time class="schedule-date" datetime="{{ $day->toDateString() }}" @if($day->isSameDay($today)) aria-current="date" @endif>
                        <span class="schedule-date-short" aria-hidden="true">{{ $day->day }}</span>
                        <span class="schedule-date-full">{{ $day->format('D, M j, Y') }}</span>
                    </time>
                    @if ($dayEvents->isNotEmpty())
                        <ul class="schedule-events" aria-label="Activities on {{ $day->format('F j') }}">
                            @foreach ($dayEvents->take(2) as $event)
                                <li>@include('workspaces.schedule-event')</li>
                            @endforeach
                        </ul>
                        @if ($dayEvents->count() > 2)
                            <details>
                                <summary>{{ $dayEvents->count() - 2 }} more {{ Str::plural('event', $dayEvents->count() - 2) }}</summary>
                                <ul class="schedule-events">
                                    @foreach ($dayEvents->skip(2) as $event)
                                        <li>@include('workspaces.schedule-event')</li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    @endif
                </li>
            @endforeach
        </ol>
    </section>
@endsection
