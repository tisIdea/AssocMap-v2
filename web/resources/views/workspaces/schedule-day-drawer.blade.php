<dialog id="schedule-day-drawer" class="inventory-dialog inventory-drawer training-drawer" aria-labelledby="schedule-day-title">
    <header class="inventory-dialog-header training-heading">
        <h2 id="schedule-day-title" tabindex="-1">Activities</h2>
        <button type="button" data-training-close>Close</button>
    </header>
    <div class="inventory-dialog-body" data-schedule-day-content></div>
</dialog>

@foreach ($events as $day => $dayEvents)
    <template id="schedule-day-{{ $day }}" data-title="{{ \Carbon\CarbonImmutable::parse($day)->format('l, F j, Y') }}">
        @foreach ($dayEvents as $event)
            <article class="workspace-card schedule-activity-preview">
                <div class="training-heading">
                    <h3>{{ $event->title }}</h3>
                    <span class="training-badge" data-state="{{ $event->state }}">{{ $event->state }}</span>
                </div>
                <dl class="training-facts">
                    <div><dt>Activity</dt><dd>{{ $event->type }}</dd></div>
                    <div><dt>Association</dt><dd>{{ $event->association_name }}</dd></div>
                    @if ($event->project_name)<div><dt>Project</dt><dd>{{ $event->project_name }}</dd></div>@endif
                    @if ($event->time)<div><dt>Time</dt><dd>{{ $event->time }} PHT</dd></div>@endif
                    @if ($event->venue)<div><dt>Venue</dt><dd>{{ $event->venue }}</dd></div>@endif
                    @if ($event->kind === 'deliveries')
                        <div><dt>Quantity received</dt><dd>{{ $event->quantity }} {{ $event->unit }}</dd></div>
                        <div><dt>Delivery date</dt><dd><time datetime="{{ $event->day }}">{{ \Carbon\CarbonImmutable::parse($event->day)->format('M j, Y') }}</time></dd></div>
                    @endif
                </dl>
                @if ($event->description)<p class="training-text">{{ $event->description }}</p>@endif
                <a class="workspace-button workspace-button-secondary"
                    href="{{ $event->kind === 'trainings' ? route($calendarRoute, ['training' => $event->id] + $calendarParams).'#training-details' : $event->url }}">
                    Open activity page<span class="sr-only"> for {{ $event->title }}</span>
                </a>
            </article>
        @endforeach
    </template>
@endforeach
