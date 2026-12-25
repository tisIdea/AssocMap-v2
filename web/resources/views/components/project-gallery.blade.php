@props(['photos', 'projectId' => null])
@if ($photos->isEmpty())
    <p>No project photos available yet.</p>
@else
    @php
        $source = fn ($photo) => $projectId ? route('projects.photos.preview', [$projectId, $photo]) : route('public.map.photo', $photo);
        $description = fn ($photo, $index) => ($photo->caption ?: 'Project photo '.($index + 1)).($projectId ? ($photo->published_at ? ' · Selected for public display' : ' · Private') : '');
    @endphp
    <section class="project-gallery" data-gallery aria-label="Project photos">
        <button type="button" data-enlarge aria-label="Enlarge project photo">
            <img data-main loading="lazy" src="{{ $source($photos->first()) }}" alt="{{ $description($photos->first(), 0) }}">
        </button>
        <p role="status" data-description>{{ $description($photos->first(), 0) }}</p>
        <div class="gallery-controls">
            <button type="button" data-step="-1" @disabled($photos->count() === 1)>Previous</button>
            <span data-position>1 / {{ $photos->count() }}</span>
            <button type="button" data-step="1" @disabled($photos->count() === 1)>Next</button>
        </div>
        <div class="gallery-strip">
            @foreach ($photos as $photo)
                <button type="button" data-thumb aria-pressed="{{ $loop->first ? 'true' : 'false' }}" aria-label="Photo {{ $loop->iteration }}. {{ $description($photo, $loop->index) }}">
                    <img loading="lazy" src="{{ $source($photo) }}" alt="{{ $description($photo, $loop->index) }}">
                </button>
            @endforeach
        </div>
        <dialog aria-label="Enlarged project photo">
            <form method="dialog"><button autofocus>Close</button></form>
            <img data-large alt="">
            <p data-description aria-live="polite"></p>
            <div class="gallery-controls">
                <button type="button" data-step="-1" @disabled($photos->count() === 1)>Previous</button>
                <span data-position></span>
                <button type="button" data-step="1" @disabled($photos->count() === 1)>Next</button>
            </div>
        </dialog>
    </section>
@endif
