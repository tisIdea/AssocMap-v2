<div class="map-association-details">
    <div class="map-details-heading">
        <h2>{{ $association->name }}</h2>
        @if ($applicationArea)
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
        @if ($applicationArea)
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
        <h3 id="map-projects-heading">{{ $pin ? 'Selected project' : 'Projects with published sites' }}</h3>
        @forelse ($projects as $project)
            <article class="map-project-card">
                <h4>{{ $project->project_name }}</h4>
                <p>{{ $project->commodity?->name ?? $project->project_type }} · {{ $project->implementation_status }}</p>
                @if ($pin)
                    <p><strong>{{ $pin->name }}</strong> · {{ $pin->barangay }}, {{ $pin->municipality }}</p>
                @endif
                <x-project-gallery :photos="$photos->get($project->id, collect())" />
            </article>
        @empty
            <p>No projects have published sites for this association.</p>
        @endforelse
    </section>
</div>
