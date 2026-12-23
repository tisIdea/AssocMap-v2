<div class="map-association-details">
    <div class="map-details-heading">
        <h2>{{ $association->name }}</h2>
        @if ($municipality->is_active)
            @include('public.application-availability')
        @else
            <span>Applications unavailable in this municipality</span>
        @endif
    </div>
    <p>{{ $association->description ?: 'No association description is available yet.' }}</p>
    <dl class="map-details-facts">
        <div><dt>Location</dt><dd>{{ $association->barangay->name }}, {{ $municipality->name }}</dd></div>
    </dl>
    <div class="map-details-actions">
        @if ($municipality->is_active)
            <a href="{{ route('public.application.profile', [$municipality, $association]) }}">View full profile</a>
            <form method="POST" action="{{ route('public.application.start', [$municipality, $association]) }}">
                @csrf
                <button type="submit" @disabled(! $association->membership_applications_open)>Apply for membership</button>
            </form>
        @endif
    </div>
    <details>
        <summary>Application requirements</summary>
        @include('public.application-requirements')
    </details>
    <section aria-labelledby="map-projects-heading">
        <h3 id="map-projects-heading">Projects with published sites</h3>
        @forelse ($projects as $project)
            <article class="map-project-card">
                <h4>{{ $project->project_name }}</h4>
                <p>{{ $project->commodity?->name ?? $project->project_type }} · {{ $project->implementation_status }}</p>
                @foreach ($photos->get($project->id, collect()) as $photo)
                    <figure>
                        <img loading="lazy" src="{{ route('public.map.photo', $photo) }}" alt="{{ $photo->caption }}">
                        <figcaption>{{ $photo->caption }}</figcaption>
                    </figure>
                @endforeach
            </article>
        @empty
            <p>No projects have published sites for this association.</p>
        @endforelse
    </section>
</div>
