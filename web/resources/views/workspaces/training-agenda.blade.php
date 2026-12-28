<section class="workspace-card training-agenda" aria-labelledby="training-agenda-heading">
    <header class="training-heading">
        <h2 id="training-agenda-heading">Activity agenda</h2>
        <span>{{ $agenda->count() }} {{ Str::plural('activity', $agenda->count()) }}</span>
    </header>
    @if ($agenda->isNotEmpty())
        <div class="training-agenda-labels" aria-hidden="true">
            <span>Date &amp; time (PHT)</span><span>Activity &amp; type</span><span>Association &amp; project</span><span>Status</span><span>Details</span>
        </div>
    @endif
    @forelse ($agenda as $event)
        <button type="button" class="training-agenda-row" data-kind="{{ $event->kind }}"
            data-schedule-day-open="{{ $event->day }}" data-activity="{{ $event->kind }}-{{ $event->id }}"
            aria-haspopup="dialog" aria-controls="schedule-day-drawer" disabled>
            <time datetime="{{ $event->day }}">{{ \Carbon\CarbonImmutable::parse($event->day)->format('M j, Y') }}
                @if ($event->time)<small>{{ $event->time }} PHT</small>@endif
            </time>
            <span><strong @class(['training-cancelled-title' => $event->state === 'Cancelled'])>{{ $event->title }}</strong>
                <small class="schedule-kind">{{ $event->type }}</small></span>
            <span>{{ $event->association_name }} @if ($event->project_name)<small>{{ $event->project_name }}</small>@endif</span>
            <span><span class="training-badge" data-state="{{ $event->state }}">{{ $event->state }}</span>
                @if ($event->kind === 'trainings' && $event->state === 'Today')<span class="training-badge" data-state="Locked">Cancellation Locked</span>@endif
            </span>
            <span class="schedule-preview-label">View</span>
        </button>
    @empty
        <p>No activities match this period and these filters.</p>
    @endforelse
</section>
