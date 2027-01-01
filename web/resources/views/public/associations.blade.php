@extends('layouts.public')
@section('title', 'Choose an association · AssocMap')
@section('content')
    @include('public.discovery-hero', ['heading' => 'Associations in '.$municipality->name, 'intro' => 'View projects and see who’s accepting applications.'])
    <div class="membership-discovery min-h-dvh bg-[#f4f6fa] px-4 py-6 sm:px-6 sm:py-8">
        <div class="mx-auto max-w-[960px]">
            @include('public.discovery-progress', ['currentStep' => 2])
        </div>
        <div class="mx-auto mt-5 grid max-w-[960px] items-start gap-4 lg:grid-cols-[minmax(0,1fr)_15rem]">
            <div class="min-w-0">
                <form role="search" aria-label="Filter associations" method="GET" action="{{ route('public.application.associations', $municipality) }}"
                    class="w-full rounded-lg border border-[#c3c6d0] bg-white p-2.5 sm:px-3">
                    <label for="association-search" class="block !text-xs font-semibold">Search associations</label>
                    <div class="mt-1 flex flex-col gap-2 sm:flex-row sm:items-stretch">
                        <div class="flex min-w-0 flex-1 items-center rounded-md border border-[#c3c6d0] bg-[#edf2fa] focus-within:border-[#125db2]">
                            <button type="submit" aria-label="Search associations" class="grid min-h-9 w-9 shrink-0 place-items-center rounded-md text-[#125db2] hover:bg-[#dce3ef]">
                                <x-icon name="magnifying-glass" stroke-width="1.5" class="size-4" />
                            </button>
                            <input id="association-search" name="q" type="search" maxlength="100" value="{{ $search }}"
                                placeholder="Search by association name…" class="min-h-9 min-w-0 flex-1 rounded-md bg-transparent pr-2 !text-xs">
                        </div>
                        <a href="{{ route('public.application') }}" class="inline-flex min-h-9 items-center justify-center gap-1.5 self-end rounded-md border border-[#c3c6d0] px-2.5 py-1 !text-xs font-semibold !text-[#125db2] hover:bg-[#ebf2fc] sm:self-auto">
                            <x-icon name="map-pin-outline" stroke-width="1.5" class="size-4 shrink-0" /> Change municipality
                        </a>
                    </div>
                    <p class="mt-2 border-t border-slate-200 pt-2 text-xs">Showing {{ $associations->total() }} {{ Str::plural('association', $associations->total()) }} in {{ $municipality->name }}</p>
                </form>
                <section class="mt-4" aria-label="Registered associations">
                    <div class="grid gap-4 md:grid-cols-2">
                        @forelse ($associations as $association)
                            <article class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-[#c3c6d0] bg-white">
                                <div class="grid h-32 place-items-center bg-slate-100 text-slate-400" aria-hidden="true">
                                    @if ($coverAvailability[$association->id] !== false)
                                        <img class="h-32 w-full object-cover" loading="lazy" alt=""
                                            src="{{ route('public.associations.cover', [$association, 'card' => 1, 'project' => $association->cover_id ? 1 : null]) }}">
                                    @elseif ($association->cover_id)
                                        <img class="h-32 w-full object-cover" loading="lazy" src="{{ route('public.map.photo', $association->cover_id) }}" alt="">
                                    @else
                                        <x-icon name="map-pin-outline" class="size-10" />
                                    @endif
                                </div>
                                <div class="flex flex-1 flex-col gap-3 p-4">
                                    <div class="grid gap-2">
                                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                            <h3 class="min-w-0 break-words">{{ $association->name }}</h3>
                                            @include('public.application-availability')
                                        </div>
                                        <p class="flex items-center gap-1 text-[13px] leading-[18px]"><x-icon name="map-pin" stroke-width="1.5" class="size-4 shrink-0 text-[#125db2]" />{{ $association->barangay->name }}, {{ $municipality->name }}</p>
                                        <p class="break-words text-sm leading-[21px]">{{ \Illuminate\Support\Str::limit($association->description ?: 'No association description is available yet.', 180) }}</p>
                                    </div>
                                    <div class="mt-auto flex justify-end border-t border-[#c3c6d0] pt-2">
                                        <a href="{{ route('public.application.profile', [$municipality, $association]) }}" class="inline-flex min-h-11 items-center gap-1 rounded-lg bg-[#125db2] px-4 text-[13px] font-bold !text-white hover:bg-[#00274e]" aria-label="View association: {{ $association->name }}">View association <x-icon name="arrow-right-outline" stroke-width="1.5" class="size-[18px]" /></a>
                                    </div>
                                </div>
                            </article>
                        @empty
                            <p>{{ $search === '' ? 'No associations are registered in this municipality yet.' : 'No associations match your search.' }}</p>
                        @endforelse
                    </div>
                    @if ($associations->hasPages()) <div class="mt-5">{{ $associations->links() }}</div> @endif
                </section>
            </div>
            @include('public.application-help-panel', ['currentStep' => 2])
        </div>
    </div>
@endsection
