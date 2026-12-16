@extends('layouts.public')
@section('title', 'Choose an association · AssocMap')
@section('content')
    <div class="bg-[#f4f6fa] px-5 py-8 sm:px-8">
        <div class="mx-auto max-w-6xl">
            @include('public.application-banner', ['applicationIntro' => 'Browse associations in your municipality.'])
            @include('public.application-progress', ['currentStep' => 2])
            <section class="mt-6" aria-labelledby="association-heading">
                <a href="{{ route('public.application') }}" class="inline-flex min-h-11 items-center text-sm font-semibold underline">Change municipality</a>
                <p class="text-xs font-bold uppercase tracking-wide">Step 2 of 7</p>
                <h2 id="association-heading" class="mt-2 text-2xl font-bold text-[#00274e]">Associations in {{ $municipality->name }}</h2>
                <form method="GET" action="{{ route('public.application.associations', $municipality) }}" class="my-4 flex max-w-md flex-wrap items-end gap-2">
                    <label class="min-w-0 flex-1 text-sm font-semibold">Search by association name
                        <input name="q" type="search" maxlength="100" value="{{ $search }}" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3">
                    </label>
                    <button class="min-h-11 rounded-lg border border-slate-300 bg-white px-4 font-semibold">Search</button>
                </form>
                <div class="grid gap-4 sm:grid-cols-2">
                    @forelse ($associations as $association)
                        <article class="min-w-0 rounded-xl border border-slate-200 bg-white p-5">
                            @if ($association->cover_photo_id)
                                <img class="mb-3 aspect-video w-full rounded-lg object-cover" loading="lazy" alt="" src="{{ route('public.application.photo', $association->cover_photo_id) }}">
                            @endif
                            <h3 class="break-words text-lg font-bold text-[#00274e]">{{ $association->name }}</h3>
                            <p class="mt-1 text-sm">{{ $association->barangay->name }}, {{ $municipality->name }}</p>
                            <p class="mt-3 break-words">{{ \Illuminate\Support\Str::limit($association->description ?: 'No association description is available yet.', 180) }}</p>
                            @include('public.application-availability')
                            <a href="{{ route('public.application.profile', [$municipality, $association]) }}" class="mt-2 inline-flex min-h-11 items-center rounded-lg border border-blue-200 px-4 text-sm font-semibold !text-[#125db2]" aria-label="View association: {{ $association->name }}">View association</a>
                        </article>
                    @empty
                        <p>{{ $search === '' ? 'No associations are registered in this municipality yet.' : 'No associations match your search.' }}</p>
                    @endforelse
                </div>
                @if ($associations->hasPages()) <div class="mt-5">{{ $associations->links() }}</div> @endif
            </section>
        </div>
    </div>
@endsection
