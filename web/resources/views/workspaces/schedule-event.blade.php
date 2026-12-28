<button type="button" class="schedule-event @if($event->state === 'Cancelled') training-event-cancelled @endif"
    data-kind="{{ $event->kind }}" data-schedule-day-open="{{ $event->day }}" data-activity="{{ $event->kind }}-{{ $event->id }}"
    aria-haspopup="dialog" aria-controls="schedule-day-drawer" disabled>
    <strong>{{ $event->title }}</strong>
    <span>{{ $event->type }} @if ($event->time) &middot; {{ $event->time }} @endif</span>
    @if ($event->state === 'Cancelled')<span>Cancelled</span>@endif
    <span class="sr-only">{{ $event->association_name }} {{ $event->project_name }}</span>
</button>
