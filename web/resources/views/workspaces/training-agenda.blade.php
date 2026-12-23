<section class="workspace-card training-agenda" aria-labelledby="training-agenda-heading">
    <header class="training-heading">
        <h2 id="training-agenda-heading">Training agenda</h2>
        <span class="training-badge" data-state="Upcoming">{{ $agenda->where('state', 'Upcoming')->count() }} upcoming</span>
    </header>
    <div class="training-agenda-labels" aria-hidden="true"><span>Date &amp; time (PHT)</span><span>Training</span><span>Venue</span><span>Status</span><span>Details</span></div>
    @forelse ($agenda->groupBy('day') as $day => $sessions)
        <div id="training-day-{{ $day }}" class="training-agenda-day">
            @foreach ($sessions as $session)
                <article class="training-agenda-row">
                    <time datetime="{{ $day }}">{{ \Carbon\CarbonImmutable::parse($day)->format('M j, Y') }} @if($session->time)<small>{{ $session->time }} PHT</small>@endif</time>
                    <div><strong @class(['training-cancelled-title' => $session->state === 'Cancelled'])>{{ $session->title }}</strong>
                        <small>{{ $session->project_name }} &middot; {{ $session->association_name }}</small></div>
                    <span>{{ $session->venue ?? 'Not recorded' }}</span>
                    <div><span class="training-badge" data-state="{{ $session->state }}">{{ $session->state }}</span>
                        @if($session->state === 'Today')<span class="training-badge" data-state="Locked">Cancellation Locked</span>@endif
                    </div>
                    <a href="{{ route($calendarRoute, ['training' => $session->id] + $calendarParams) }}">View details<span class="sr-only"> for {{ $session->title }}</span></a>
                </article>
            @endforeach
        </div>
    @empty
        <p>No training sessions in this period.</p>
    @endforelse
</section>
