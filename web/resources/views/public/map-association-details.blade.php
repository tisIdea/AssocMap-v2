<div class="map-association-details">
    <div class="map-details-heading">
        <p class="map-eyebrow">Association overview</p>
        <h2>{{ $association->name }}</h2>
        @if ($municipality->is_active)
            @include('public.application-availability')
        @else
            <span>Applications unavailable in this municipality</span>
        @endif
    </div>
    <p>{{ $association->description ?: 'No association description is available yet.' }}</p>
    <dl class="map-details-facts">
        <div><dt><x-icon name="map-pin-outline" /> Association location</dt><dd>{{ $association->barangay->name }}, {{ $municipality->name }}</dd></div>
        <div><dt><x-icon name="user-round" /> Assigned Field Officer</dt><dd>{{ $association->currentFieldAssignment?->officer?->is_active ? trim($association->currentFieldAssignment->officer->first_name.' '.$association->currentFieldAssignment->officer->last_name) : 'No current assignment' }}</dd></div>
    </dl>
    <div class="map-details-actions">
        @if ($municipality->is_active)<a href="{{ route('public.application.profile', [$municipality, $association]) }}">View full profile</a>@endif
        <form method="POST" action="{{ route('public.application.start', [$municipality, $association]) }}">
            @csrf
            <button type="submit" @disabled(! $municipality->is_active || ! app(\App\Services\MembershipIntake::class)->isOpen($association))>Apply for membership</button>
        </form>
    </div>
    <details>
        <summary><x-icon name="clipboard-check-outline" /> Application requirements</summary>
        @include('public.application-requirements')
    </details>
    <section aria-labelledby="map-projects-heading">
        <h3 id="map-projects-heading"><x-icon name="building" /> Association projects</h3>
        @forelse ($projects as $project)
            <article class="map-project-card">
                <h4>{{ $project->project_name }}</h4>
                <p>{{ $project->project_description ?: 'No project description is available yet.' }}</p>
                <p>{{ $project->commodity?->name ?? $project->project_type }} · {{ $project->implementation_status }}</p>
                @foreach ($photos->get($project->id, collect()) as $photo)
                    <figure><a href="{{ route('public.application.photo', $photo) }}"><img loading="lazy" src="{{ route('public.application.photo', $photo) }}" alt="{{ $photo->caption }}"></a><figcaption>{{ $photo->caption }}</figcaption></figure>
                @endforeach
            </article>
        @empty
            <p>No projects are listed for this association yet.</p>
        @endforelse
        @if ($projects->count() === 12)<p>See the full profile for all projects.</p>@endif
    </section>
</div>
