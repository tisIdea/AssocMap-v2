@extends('layouts.public')
@section('title', 'Select a municipality · AssocMap')
@section('content')
    @include('public.discovery-hero', ['heading' => 'Select your municipality', 'intro' => 'Choose where you live to find community livelihood associations in your municipality.'])
    <div class="membership-discovery min-h-dvh bg-[#f4f6fa] px-4 py-5 sm:px-6 sm:py-6">
        <div class="mx-auto max-w-[1120px]">
            <div class="mx-auto max-w-[960px]">
                @include('public.discovery-progress', ['currentStep' => 1])
            </div>
            <div class="mx-auto mt-5 grid max-w-[520px] items-start gap-4 lg:max-w-none lg:grid-cols-[minmax(0,1fr)_minmax(0,28rem)] lg:gap-6 lg:[&>aside]:order-first">
                <section class="mx-auto w-full max-w-[520px] rounded-xl border border-[#c3c6d0] bg-white p-4 sm:p-5" aria-labelledby="municipality-heading">
                    <div class="border-b border-[#c3c6d0] pb-4">
                        <div class="flex items-start justify-between gap-3">
                            <p class="shrink-0 text-xs font-bold uppercase tracking-wide text-[#125db2]">Step 1 of 7</p>
                            @include('public.application-required-note')
                        </div>
                        <h2 id="municipality-heading" class="mt-1 text-[22px] font-semibold leading-[30px] text-[#00274e]">Choose where you live</h2>
                    </div>
                    @if (session('status')) <p role="status" class="mt-3">{{ session('status') }}</p> @endif
                        <form method="GET" action="{{ route('public.application.municipality.choose') }}" class="mt-4">
                            <label for="municipality" class="block text-sm font-bold">Municipality of residence <span class="text-[#ba1a1a]" aria-hidden="true">*</span></label>
                            <select id="municipality" name="municipality" required @disabled($municipalities->isEmpty()) class="mt-1 min-h-11 w-full rounded-lg border border-[#c3c6d0] bg-white px-3 text-sm">
                                <option value="">{{ $municipalities->isEmpty() ? 'No municipalities available' : 'Choose a municipality' }}</option>
                                @foreach ($municipalities as $municipality)
                                    <option value="{{ $municipality->id }}">{{ $municipality->name }}</option>
                                @endforeach
                            </select>
                            @error('municipality') <p role="alert" class="mt-2">{{ $message }}</p> @enderror
                            <div class="mt-4 flex justify-end border-t border-[#c3c6d0] pt-2">
                                <button @disabled($municipalities->isEmpty()) class="application-primary inline-flex min-h-9 items-center justify-center gap-1.5 rounded-md bg-[#125db2] px-3 text-xs font-bold !text-white hover:bg-[#00274e] disabled:opacity-50">
                                    Show associations <x-icon name="arrow-right-outline" stroke-width="1.5" class="size-4" />
                                </button>
                            </div>
                        </form>
                    @if ($municipalities->isEmpty())
                        <p class="mt-3">No municipalities are available for membership applications right now.</p>
                    @endif
                    @if ($previewAvailable)
                        <a class="mt-4 inline-block underline" href="{{ route('public.application.preview') }}">Open simulated application form</a>
                    @endif
                </section>
                @include('public.application-help-panel', ['currentStep' => 1])
            </div>
        </div>
    </div>
@endsection
