<section class="gallery-management" data-manager>
    @unless ($compact ?? false)
        <h3>Manage Project Photos</h3>
        <p>These photos are shared across all sites belonging to this project.</p>
    @endunless
    @if ($photos->isNotEmpty())
        <p>{{ $photos->whereNotNull('published_at')->count() }} of {{ $photos->count() }} photos selected for public display.</p>
        <x-project-gallery :photos="$photos" :project-id="$projectId" />
    @endif
    @if ($managePhotos)
        <details id="project-photos">
            <summary>Manage Photos</summary>
            <p>Photos are optional but recommended. Upload up to 10 photos per project. JPG, JPEG or PNG only. Maximum 8 MB per photo.</p>
            <p data-count="{{ $photos->count() }}" role="status">{{ $photos->count() }}/10 photos uploaded</p>
            <form method="POST" action="{{ route('projects.photos.store', $projectId) }}" enctype="multipart/form-data" data-uploads>
                @csrf
                <fieldset @disabled($photos->count() >= 10)>
                    <legend>Drop photos here or choose files</legend>
                    <button type="button" data-choose>Upload Photos</button>
                    <input type="file" multiple accept="image/jpeg,image/png" data-files aria-label="Choose photos" hidden>
                    <button type="button" data-camera>Take a photo</button>
                    <input type="file" capture="environment" accept="image/jpeg,image/png" data-files aria-label="Camera" hidden>
                </fieldset>
            </form>
            <div data-progress role="status"></div>
            @foreach ($photos as $photo)
                @php($params = [$projectId, $photo])
                <article>
                    <img loading="lazy" src="{{ route('projects.photos.preview', $params) }}" alt="{{ $photo->caption ?: 'Project photo '.$loop->iteration }}">
                    <strong>{{ $photo->published_at ? 'Selected for public display' : 'Private' }}</strong>
                    <form method="POST" action="{{ route('projects.photos.caption', $params) }}">
                        @csrf
                        @method('PATCH')
                        <label>Caption<input name="caption" value="{{ $photo->caption }}" maxlength="160"></label>
                        <button>Save caption</button>
                    </form>
                    <form method="POST" action="{{ route('projects.photos.visibility', $params) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="published" value="{{ $photo->published_at ? 0 : 1 }}">
                        <button>{{ $photo->published_at ? 'Unpublish photo' : 'Publish photo' }}</button>
                    </form>
                    <label>Replace photo<input type="file" accept="image/jpeg,image/png" data-replace="{{ route('projects.photos.replace', $params) }}" data-public="{{ (int) (bool) $photo->published_at }}"></label>
                    <form method="POST" action="{{ route('projects.photos.remove', $params) }}" data-confirm="Remove this photo from all sites of this project? This cannot be undone.">
                        @csrf
                        @method('DELETE')
                        <button>Remove photo</button>
                    </form>
                </article>
            @endforeach
        </details>
    @elseif ($photos->whereNotNull('published_at')->isNotEmpty())
        <details>
            <summary>Unpublish photos for privacy or safety</summary>
            @foreach ($photos->whereNotNull('published_at') as $photo)
                <form class="admin-stacked-form" method="POST" action="{{ route('projects.photos.visibility', [$projectId, $photo]) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="published" value="0">
                    <img loading="lazy" src="{{ route('projects.photos.preview', [$projectId, $photo]) }}" alt="{{ $photo->caption ?: 'Project photo '.$loop->iteration }}">
                    <label>Privacy or safety reason for removing this photo from all public sites
                        <textarea name="reason" required maxlength="2000"></textarea>
                    </label>
                    <button class="workspace-button" type="submit">Unpublish photo</button>
                </form>
            @endforeach
        </details>
    @endif
</section>
