<a class="schedule-event @if($event->state === 'Cancelled') training-event-cancelled @endif"
    href="{{ $event->kind === 'trainings' ? route($calendarRoute, ['training' => $event->id] + $calendarParams) : $event->url }}">
    <strong>{{ $event->title }}</strong>
    <span>{{ $event->type }} @if ($event->time) &middot; {{ $event->time }} @endif</span>
    <span>{{ $event->project_name ?? $event->association_name }}</span>
    @if ($event->kind === 'deliveries')
        <span>{{ $event->state }} &middot; {{ $event->quantity }} {{ $event->unit }}</span>
    @else
        <span>{{ $event->state }}</span>
    @endif
</a>
