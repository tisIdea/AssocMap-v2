@props(['association', 'editable' => false])
@inject('covers', 'App\Services\AssociationCovers')
@php($hasCover = $covers->available($association->id))

@if ($editable || $hasCover)
    <section class="association-cover" aria-label="Association cover photo" data-association-cover>
        @if ($editable)
            <h2>Public cover photo</h2>
            <p class="admin-record-note" id="cover-help">Choose a wide JPG or PNG up to 5 MB and 12 million pixels. Anyone can see it once saved.</p>
        @endif
        <img @if ($hasCover) src="{{ route('public.associations.cover', $association) }}" @else hidden @endif
            alt="Cover photo for {{ $association->name }}" loading="lazy" data-cover-preview>
        @if ($editable)
            @if ($hasCover === null)
                <p role="alert">The current cover could not be checked. Refresh the page to try again.</p>
            @endif
            <form method="POST" action="{{ route('associations.cover.update', $association) }}" enctype="multipart/form-data" data-cover-upload>
                @csrf
                <label for="association-cover" class="workspace-sr-only">{{ $hasCover ? 'Replace cover photo' : 'Choose cover photo' }}</label>
                <input id="association-cover" type="file" name="cover" accept="image/jpeg,image/png" required
                    aria-describedby="cover-help cover-error" @error('cover') aria-invalid="true" @enderror>
                <p id="cover-error" class="error" role="alert">@error('cover'){{ $message }}@enderror</p>
                <div class="admin-record-actions">
                    <button type="submit" class="workspace-button">{{ $hasCover ? 'Replace cover photo' : 'Save cover photo' }}</button>
                    <button type="reset" class="workspace-button workspace-button-secondary" hidden>Cancel</button>
                </div>
            </form>
            @if ($hasCover)
                <details>
                    <summary>Remove cover photo</summary>
                    <form method="POST" action="{{ route('associations.cover.update', $association) }}">
                        @csrf
                        @method('DELETE')
                        <p class="admin-record-note">This removes the association cover. Published project photos will stay available.</p>
                        <button type="submit" class="workspace-button workspace-button-secondary">Confirm removal</button>
                    </form>
                </details>
            @endif
        @endif
    </section>
@endif
