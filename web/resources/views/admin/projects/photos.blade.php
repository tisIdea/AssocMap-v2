@extends('layouts.admin')
@section('title', 'Project photos')
@section('content')
    <x-admin.page-header title="Project photos" :back="route('admin.projects.show', $project)" back-label="Back to project" />
    <x-admin.feedback heading="The photo could not be saved." />
    <section class="workspace-card admin-record-panel">
        <h2 class="text-lg font-semibold">{{ $project->project_name }}</h2>
        @unless ($project->archived_at)
            <form method="POST" action="{{ route('admin.projects.photos.store', $project) }}" enctype="multipart/form-data" class="mt-4 space-y-3">
                @csrf
                <label class="block font-semibold">Project picture
                    <input class="block w-full" type="file" name="photo" accept="image/jpeg,image/png,image/webp" required>
                </label>
                <p class="text-sm">Choose a JPG, PNG, or WebP up to 5 MB. Remove location metadata and use pictures cleared for public viewing before publishing.</p>
                <label class="block font-semibold">Caption
                    <input class="block w-full rounded-lg border border-slate-300 p-2" name="caption" maxlength="160" required value="{{ old('caption') }}">
                </label>
                <button class="workspace-button" type="submit">Upload privately</button>
            </form>
        @endunless
        <ul class="mt-5 grid gap-4 sm:grid-cols-2">
            @forelse ($photos as $photo)
                <li class="rounded-lg border border-slate-200 p-4">
                    <img class="h-44 w-full rounded-lg object-contain" loading="lazy" src="{{ route('admin.projects.photos.preview', [$project, $photo]) }}" alt="{{ $photo->caption }}">
                    <p class="mt-2 break-words">{{ $photo->caption }}</p>
                    <p class="text-sm">{{ $photo->published_at ? 'Approved for public display' : 'Private' }}</p>
                    @if ($photo->published_at || ! $project->archived_at)
                        <form method="POST" action="{{ route('admin.projects.photos.visibility', [$project, $photo]) }}" class="mt-2">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="published" value="{{ $photo->published_at ? 0 : 1 }}">
                            <button class="workspace-button" type="submit">{{ $photo->published_at ? 'Make private' : 'Approve for public display' }}</button>
                        </form>
                    @endif
                </li>
            @empty
                <li>No pictures have been uploaded.</li>
            @endforelse
        </ul>
        <x-admin.record-pagination :records="$photos" label="Photo pages" />
    </section>
@endsection
