<a class="schedule-event" href="{{ $event->url }}">
    <strong>{{ $event->title }}</strong>
    <span>{{ $event->type }} @if ($event->time) &middot; {{ $event->time }} @endif</span>
    <span>{{ $event->project_name ?? $event->association_name }}</span>
    <span>{{ $event->state }}</span>
</a>
