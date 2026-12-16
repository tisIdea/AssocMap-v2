@extends('layouts.public')
@section('title', 'Select a municipality · AssocMap')
@section('content')
    <div class="bg-[#f4f6fa] px-5 py-8 sm:px-8">
        <div class="mx-auto max-w-6xl">
            @include('public.application-banner', ['applicationIntro' => 'Find an association in the municipality where you live.'])
            @include('public.application-progress', ['currentStep' => 1])
            <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-8" aria-labelledby="municipality-heading">
                <p class="text-xs font-bold uppercase tracking-wide">Step 1 of 7</p>
                <h2 id="municipality-heading" class="mt-2 text-2xl font-bold text-[#00274e]">Select your municipality</h2>
                <p class="mt-2 text-sm">Select the municipality where you actually live. You can apply only to an association in that municipality.</p>
                @if (session('status')) <p role="status" class="mt-3">{{ session('status') }}</p> @endif
                    <form method="GET" action="{{ route('public.application.municipality.choose') }}" class="mt-5 max-w-md">
                        <label for="municipality" class="block text-sm font-semibold">Municipality of residence</label>
                        <select id="municipality" name="municipality" required @disabled($municipalities->isEmpty()) class="mt-2 min-h-12 w-full rounded-lg border border-slate-300 bg-white px-3">
                            <option value="">{{ $municipalities->isEmpty() ? 'No municipalities available' : 'Choose a municipality' }}</option>
                            @foreach ($municipalities as $municipality)
                                <option value="{{ $municipality->id }}">{{ $municipality->name }}</option>
                            @endforeach
                        </select>
                        @error('municipality') <p role="alert" class="mt-2">{{ $message }}</p> @enderror
                        <button @disabled($municipalities->isEmpty()) class="application-primary mt-4 min-h-12 rounded-lg bg-[#125db2] px-5 font-semibold !text-white disabled:opacity-50">Show associations</button>
                    </form>
                @if ($municipalities->isEmpty())
                    <p class="mt-3">No municipalities are available for membership applications right now.</p>
                @endif
                @if ($previewAvailable)
                    <a class="mt-4 inline-block underline" href="{{ route('public.application.preview') }}">Open simulated application form</a>
                @endif
            </section>
        </div>
    </div>
@endsection
