@extends('layouts.public')
@section('title', $association->name.' · AssocMap')
@section('content')
    <div class="bg-[#f4f6fa] px-5 py-8 sm:px-8">
        <div class="mx-auto max-w-6xl">
            @include('public.application-banner', ['applicationIntro' => 'Review the association before you apply.'])
            @include('public.application-progress', ['currentStep' => 3])
            <div class="mt-6 flex flex-wrap gap-x-5">
                <a class="inline-flex min-h-11 items-center text-sm font-semibold underline" href="{{ route('public.application.associations', $municipality) }}">Back to associations</a>
                <a class="inline-flex min-h-11 items-center text-sm font-semibold underline" href="{{ route('public.application') }}">Change municipality</a>
            </div>
            <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-8" aria-labelledby="profile-heading">
                <p class="text-xs font-bold uppercase tracking-wide">Step 3 of 7</p>
                <h2 id="profile-heading" class="mt-2 break-words text-2xl font-bold text-[#00274e]">{{ $association->name }}</h2>
                <p class="mt-2 break-words whitespace-pre-line">{{ $association->description ?: 'No association description is available yet.' }}</p>
                <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    <div><dt class="font-semibold">Location</dt><dd>{{ $association->barangay->name }}, {{ $municipality->name }}</dd></div>
                    <div><dt class="font-semibold">Established</dt><dd>{{ $association->established_on?->format('M j, Y') ?? 'Not recorded' }}</dd></div>
                    <div><dt class="font-semibold">Active members</dt><dd>{{ $association->member_count }}</dd></div>
                    <div><dt class="font-semibold">Assigned Field Officer</dt><dd>{{ $association->currentFieldAssignment?->officer?->is_active ? trim($association->currentFieldAssignment->officer->first_name.' '.$association->currentFieldAssignment->officer->last_name) : 'No current assignment' }}</dd></div>
                    <div><dt class="font-semibold">Association President</dt><dd>{{ $association->currentPresidentTerm ? trim($association->currentPresidentTerm->membership->first_name.' '.$association->currentPresidentTerm->membership->last_name) : 'No current president' }}</dd></div>
                </dl>
                @include('public.application-availability')
                <form method="POST" action="{{ route('public.application.start', [$municipality, $association]) }}" class="mt-4">
                    @csrf
                    <button @disabled(! $association->membership_applications_open) class="application-primary min-h-12 rounded-lg bg-[#125db2] px-5 font-semibold !text-white disabled:cursor-not-allowed disabled:opacity-50">Apply for membership</button>
                </form>
            </section>
            <section class="mt-6" aria-labelledby="project-heading">
                <h2 id="project-heading" class="text-xl font-bold text-[#00274e]">Association projects and activities</h2>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    @forelse ($projects as $project)
                        <article class="min-w-0 rounded-xl border border-slate-200 bg-white p-5">
                            <h3 class="break-words font-bold text-[#00274e]">{{ $project->project_name }}</h3>
                            <p class="mt-2 break-words whitespace-pre-line">{{ $project->project_description ?: 'No project description is available yet.' }}</p>
                            <p class="mt-2 text-sm">{{ $project->commodity?->name ?? $project->project_type }} · {{ $project->implementation_status }}</p>
                            @foreach ($locations->get($project->id, collect())->unique('barangay') as $location)
                                <p class="mt-1 text-sm">{{ $location->barangay }}, {{ $location->municipality }}</p>
                            @endforeach
                            @if ($photos->has($project->id))
                                <div class="mt-3 grid grid-cols-1 gap-3 min-[400px]:grid-cols-2">
                                    @foreach ($photos->get($project->id) as $photo)
                                        <figure class="min-w-0">
                                            <a href="{{ route('public.application.photo', $photo) }}" class="block rounded-lg focus-visible:outline-2" aria-label="View full size: {{ $photo->caption }}">
                                                <img class="aspect-video w-full rounded-lg object-cover" loading="lazy" alt="{{ $photo->caption }}" src="{{ route('public.application.photo', $photo) }}">
                                            </a>
                                            <figcaption class="mt-1 break-words text-xs text-slate-700">{{ $photo->caption }}</figcaption>
                                        </figure>
                                    @endforeach
                                </div>
                            @else
                                <p class="mt-2 text-sm">No public project pictures are available.</p>
                            @endif
                        </article>
                    @empty
                        <p>No projects are listed for this association yet.</p>
                    @endforelse
                </div>
                @if ($projects->hasPages()) <div class="mt-5">{{ $projects->links() }}</div> @endif
            </section>
        </div>
    </div>
@endsection
