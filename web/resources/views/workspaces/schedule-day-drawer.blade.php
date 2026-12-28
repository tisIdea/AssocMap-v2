<dialog id="schedule-day-drawer" class="inventory-dialog inventory-drawer training-drawer" aria-labelledby="schedule-day-title">
    <header class="inventory-dialog-header training-heading">
        <h2 id="schedule-day-title" tabindex="-1">Activities</h2>
        <button type="button" data-training-close>Close</button>
    </header>
    <div class="inventory-dialog-body" data-schedule-day-content></div>
</dialog>

@foreach ($events as $day => $dayEvents)
    <template id="schedule-day-{{ $day }}">
        @foreach ($dayEvents as $event)
            <article class="schedule-activity-preview" data-activity="{{ $event->kind }}-{{ $event->id }}" data-kind="{{ $event->kind }}" tabindex="-1">
                <div class="training-heading">
                    <h3>{{ $event->title }}</h3>
                    <span class="training-badge" data-state="{{ $event->state }}">{{ $event->state }}</span>
                </div>
                <dl class="training-facts">
                    <div><dt>Type</dt><dd>{{ $event->type }}</dd></div>
                    <div><dt>Association</dt><dd>{{ $event->association_name }}</dd></div>
                    @if ($event->project_name)<div><dt>Project</dt><dd>{{ $event->project_name }}</dd></div>@endif
                    <div><dt>{{ $event->kind === 'deliveries' ? 'Delivery date' : 'Date' }}</dt>
                        <dd><time datetime="{{ $event->day }}">{{ \Carbon\CarbonImmutable::parse($event->day)->format('M j, Y') }}</time></dd></div>
                    @if ($event->time)<div><dt>Time</dt><dd>{{ $event->time }} PHT</dd></div>@endif
                    @if ($event->venue)<div><dt>Venue</dt><dd>{{ $event->venue }}</dd></div>@endif
                    @if ($event->quantity !== null)
                        <div><dt>{{ $event->kind === 'deliveries' ? 'Quantity received' : 'Harvest quantity' }}</dt><dd>{{ $event->quantity }} {{ $event->unit }}</dd></div>
                    @endif
                </dl>
                @if ($event->description)<p class="training-text">{{ $event->description }}</p>@endif
                @if ($event->kind === 'trainings' || $event->url)
                    <a class="workspace-button workspace-button-secondary"
                        href="{{ $event->kind === 'trainings' ? route($calendarRoute, ['training' => $event->id] + $calendarParams).'#training-details' : $event->url }}">
                        View details<span class="sr-only"> for {{ $event->title }}</span>
                    </a>
                @endif
            </article>
        @endforeach
    </template>
@endforeach
