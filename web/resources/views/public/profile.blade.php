@extends('layouts.public')
@section('title', $association->name.' · AssocMap')
@section('content')
    @push('styles') @vite('resources/css/membership-flow.css') @endpush
    <div class="membership-discovery">
        <x-membership-hero :title="$association->name" :description="$association->barangay->name.', '.$municipality->name" />
    </div>
    <div class="membership-discovery min-h-dvh bg-[#f4f6fa] px-4 py-5 sm:px-6 sm:py-6">
        <div class="mx-auto max-w-[960px]">
            @include('public.discovery-progress', ['currentStep' => 3])
            @include('public.application-availability')
            <div class="mt-4 grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_15rem]">
                <div class="min-w-0">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <a class="inline-flex min-h-9 items-center gap-1.5 rounded-md border border-[#c3c6d0] bg-white px-3 !text-xs font-semibold !text-[#125db2] hover:border-[#125db2] hover:bg-[#ebf2fc]" href="{{ route('public.application.associations', $municipality) }}">
                            <x-icon name="arrow-left-outline" stroke-width="1.5" class="size-4" /> Back to associations
                        </a>
                        <a class="inline-flex min-h-9 items-center gap-1.5 rounded-md border border-[#c3c6d0] bg-white px-3 !text-xs font-semibold !text-[#125db2] hover:border-[#125db2] hover:bg-[#ebf2fc]" href="{{ route('public.application') }}">
                            <x-icon name="map-pin-outline" stroke-width="1.5" class="size-4" /> Change municipality
                        </a>
                        <div class="flex flex-wrap items-center gap-2 lg:ml-auto">
                            <form method="POST" action="{{ route('public.application.start', [$municipality, $association]) }}">
                                @csrf
                                <button @disabled(! $association->membership_applications_open) class="application-primary inline-flex min-h-9 items-center gap-1.5 rounded-md bg-[#125db2] px-3 !text-xs font-semibold !text-white hover:bg-[#00274e] disabled:cursor-not-allowed disabled:opacity-50"><x-icon name="clipboard-check-outline" stroke-width="1.5" class="size-4" /> Apply for membership</button>
                            </form>
                        </div>
                    </div>
                    <section class="rounded-xl border border-[#c3c6d0] bg-white p-3 sm:p-4" aria-labelledby="profile-heading">
                        <div class="border-b border-[#c3c6d0] pb-3">
                            @inject('covers', 'App\Services\AssociationCovers')
                            @if ($covers->available($association->id))
                                <img class="mb-4 aspect-[3/1] w-full rounded-lg object-cover" loading="lazy"
                                    src="{{ route('public.associations.cover', $association) }}" alt="Cover photo for {{ $association->name }}">
                            @endif
                            <h2 id="profile-heading" class="font-semibold text-[#00274e]">Association overview</h2>
                            <p class="mt-1 max-w-prose break-words whitespace-pre-line !text-xs leading-5">{{ $association->description ?: 'No association description is available yet.' }}</p>
                        </div>
                        <dl class="mt-3 grid gap-2 !text-xs sm:grid-cols-2 lg:grid-cols-3 [&>div]:min-w-0 [&>div]:rounded-md [&>div]:border [&>div]:border-slate-200 [&>div]:bg-[#edf2fa] [&>div]:p-2.5 [&_dt]:mb-1 [&_dt]:text-[10px] [&_dt]:uppercase [&_dd]:break-words [&_dd]:font-semibold">
                            <div><dt class="font-semibold">Location</dt><dd>{{ $association->barangay->name }}, {{ $municipality->name }}</dd></div>
                            <div><dt class="font-semibold">Established</dt><dd>{{ $association->established_on?->format('M j, Y') ?? 'Not recorded' }}</dd></div>
                            <div><dt class="font-semibold">Active members</dt><dd>{{ $association->member_count }}</dd></div>
                            <div><dt class="font-semibold">Assigned Officer</dt><dd>{{ $association->currentFieldAssignment?->officer?->is_active ? trim($association->currentFieldAssignment->officer->first_name.' '.$association->currentFieldAssignment->officer->last_name) : 'No current assignment' }}</dd></div>
                            <div><dt class="font-semibold">Association President</dt><dd>{{ $association->currentPresidentTerm ? trim($association->currentPresidentTerm->membership->first_name.' '.$association->currentPresidentTerm->membership->last_name) : 'No current president' }}</dd></div>
                        </dl>
                    </section>
                    <section class="mt-4" aria-labelledby="project-heading">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <h2 id="project-heading" class="text-[22px] font-semibold leading-[30px] text-[#00274e]">Association projects and activities</h2>
                        </div>
                        <div class="mt-3 grid gap-4 sm:grid-cols-2">
                            @forelse ($projects ?? [] as $project)
                                <article class="min-w-0 rounded-xl border border-slate-200 bg-white p-3 sm:p-4">
                                    <h3 class="break-words font-bold text-[#00274e]">{{ $project->project_name }}</h3>
                                    <p class="mt-2 !text-xs">{{ $project->commodity?->name ?? $project->project_type }} · {{ $project->implementation_status }}</p>
                                    @foreach ($locations->get($project->id, collect())->unique('barangay') as $location)
                                        <p class="mt-1 !text-xs">{{ $location->barangay }}, {{ $location->municipality }}</p>
                                    @endforeach
                                </article>
                            @empty
                                <p>No projects have published sites for this association.</p>
                            @endforelse
                        </div>
                        @if ($projects?->hasPages()) <div class="mt-5">{{ $projects->links() }}</div> @endif
                    </section>
                </div>
                @include('public.application-help-panel', ['currentStep' => 3])
            </div>
        </div>
    </div>
@endsection
