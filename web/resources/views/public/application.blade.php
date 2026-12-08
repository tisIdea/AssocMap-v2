{{-- Shows the membership application steps and review dialogs. --}}
@extends('layouts.public')

@section('title', 'Apply for membership · AssocMap')

@section('content')
<div class="bg-[#f4f6fa] px-5 py-10 sm:px-8 sm:py-14">
    <div class="mx-auto max-w-6xl">
        <header class="flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
            <div class="max-w-3xl">
                <span class="text-xs font-bold uppercase tracking-[0.16em] text-[#125db2]">Membership application</span>
                <h1 class="mt-3 text-3xl font-bold tracking-tight text-[#00274e] sm:text-4xl">Apply to join an association</h1>
                <p class="mt-3 text-base leading-7 text-slate-600">Complete your details and prepare your supporting documents.</p>
            </div>
            <a href="{{ route('public.application.tracking') }}" class="group flex min-h-16 items-center gap-4 rounded-xl border border-[#dce3ef] bg-white px-5 py-4 shadow-sm transition-colors hover:border-[#125db2] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#125db2] motion-reduce:transition-none lg:shrink-0">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#125db2]" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M12 3 4.5 6v5.25c0 4.6 3.2 8.7 7.5 9.75 4.3-1.05 7.5-5.15 7.5-9.75V6L12 3Z"/></svg></span>
                <span class="min-w-0 text-sm leading-6"><span class="block text-slate-600">Already submitted an application?</span><span class="inline-flex items-center gap-2 font-bold text-[#125db2]">Track your application <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17.25 8.25 21 12m0 0-3.75 3.75M21 12H3"/></svg></span></span>
            </a>
        </header>


        <nav class="mt-8 rounded-xl border border-[#dce3ef] bg-white px-5 py-5 sm:px-7" aria-label="Application progress">
            <ol class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach (['ID & personal', 'Contact & livelihood', 'Documents', 'Review & submit'] as $step)
                    <li data-progress="{{ $loop->iteration }}" class="flex items-center gap-3 text-sm font-semibold {{ $loop->first ? 'text-[#125db2]' : 'text-slate-500' }}">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full {{ $loop->first ? 'bg-[#125db2] text-white' : 'bg-[#edf2fa] text-[#526679]' }}">{{ $loop->iteration }}</span>
                        <div class="min-w-0"><span class="block text-xs font-semibold">Step {{ $loop->iteration }}</span><span class="block text-sm font-semibold leading-5">{{ $step }}</span></div>
                    </li>
                @endforeach
            </ol>
        </nav>

        <div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_17rem]">
            <div data-application-step="1" class="space-y-6">
                <section class="rounded-xl border border-[#dce3ef] bg-white p-6 shadow-sm sm:p-8" aria-labelledby="association-heading">
                    <div class="border-b border-slate-200 pb-4"><span class="block text-xs font-bold uppercase tracking-wider text-[#125db2]">Step 1 of 4</span><h2 id="association-heading" tabindex="-1" class="mt-2 text-2xl font-bold text-[#00274e]">Select an association</h2></div>
                    <p class="mt-2 text-sm leading-6">Choose the association you would like to join.</p>
                    @csrf
                    <label class="mt-6 block text-sm font-semibold text-[#00274e]">Association <span class="font-bold text-red-700" aria-hidden="true">*</span><span class="sr-only"> (required)</span>
                        <select required data-association data-associations-url="{{ route('public.application.associations') }}" class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 bg-white px-4 text-slate-700"><option value="">Loading associations…</option></select>
                    </label>
                    <p data-association-status role="status" class="mt-2 text-sm text-slate-600"></p>
                </section>

                <section class="rounded-xl border border-[#dce3ef] bg-white p-6 shadow-sm sm:p-8" aria-labelledby="personal-heading">
                <div class="border-b border-slate-200 pb-4"><h2 id="personal-heading" class="text-2xl font-bold text-[#00274e]">ID and personal information</h2>
                <p class="mt-2 text-sm leading-6">Fields marked <span class="font-bold text-red-700" aria-hidden="true">*</span> are required.</p></div>

                <fieldset class="mt-7 space-y-6">
                    <label class="block text-sm font-semibold text-[#00274e]">ID type <span class="font-bold text-red-700" aria-hidden="true">*</span><span class="sr-only"> (required)</span>
                        <select required data-id-type class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 bg-white px-4 text-slate-700">
                            <option value="">Select an ID type</option><option value="PhilSys ID">Physical PhilSys ID</option><option value="ePhilID">Printed / digital National ID</option><option>Driver's license</option><option>Voter's ID</option>
                        </select>
                    </label>
                    <p data-id-type-hint class="rounded-lg bg-[#edf4fc] px-4 py-3 text-sm text-[#0f3d6e]">Select your ID type to see capture instructions.</p>
                    <section data-id-capture data-id-side="front" hidden class="id-upload-card" aria-labelledby="id-upload-title">
                        <header class="id-upload-header">
                            <span class="id-upload-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 7.5h1.22a1.5 1.5 0 001.34-.83l.38-.76A1.5 1.5 0 0111.03 5.1h1.94a1.5 1.5 0 011.34.81l.38.76a1.5 1.5 0 001.34.83h1.22A2.25 2.25 0 0119.5 9.75v6A2.25 2.25 0 0117.25 18h-10.5a2.25 2.25 0 01-2.25-2.25v-6A2.25 2.25 0 016.75 7.5z"/><circle cx="12" cy="12.75" r="3"/></svg></span>
                            <div><h3 id="id-upload-title">Add your ID image</h3><p>Use your camera or select a JPG or PNG up to 5 MB.</p></div>
                        </header>
                        <div data-id-side-selector class="id-side-selector" aria-label="Choose ID side">
                            <button type="button" data-id-side-button="front" aria-pressed="true"><span data-id-side-label="front">Front of ID</span><span data-id-side-state="front" class="id-side-state">Not added</span></button>
                            <button type="button" data-id-side-button="back" aria-pressed="false"><span data-id-side-label="back">Back of ID</span><span data-id-side-state="back" class="id-side-state">Not added</span></button>
                        </div>
                        <p data-id-side-summary class="sr-only" aria-live="polite"></p>
                        <div data-id-camera-panel hidden class="id-camera-panel">
                            <div class="id-camera-view"><video data-id-video autoplay muted playsinline aria-label="Live camera view"></video><span class="id-camera-guide" aria-hidden="true"></span><canvas data-id-live-outline class="id-camera-outline" aria-hidden="true"></canvas></div>
                            <p data-id-live-guidance role="status" aria-live="polite" class="id-camera-message">Place the entire ID inside the guide in good lighting.</p>
                            <div class="id-upload-actions"><button type="button" data-id-snapshot class="id-upload-primary">Take photo</button><button type="button" data-id-camera-cancel class="id-upload-secondary">Cancel</button></div>
                        </div>
                        <div data-id-empty class="id-upload-empty">
                            <div class="id-card-art" data-id-art="card" aria-hidden="true"><span class="id-art-title" data-id-art-title>ID</span><span class="id-art-avatar"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="8" r="3"/><path d="M6 19c0-3.3 2.7-5.5 6-5.5s6 2.2 6 5.5"/></svg></span><span class="id-art-line"></span><span class="id-art-line id-art-line-short"></span></div>
                            <p data-id-prompt class="id-upload-prompt">Add your ID image</p>
                            <p class="id-upload-help">Place it on a plain, well-lit surface with all corners visible.</p>
                            <div data-id-empty-actions></div>
                        </div>
                        <div data-id-preview-panel hidden class="id-preview-panel">
                            <div class="id-preview-heading"><strong data-id-preview-label>ID preview</strong><button type="button" data-clear-id class="id-remove">Remove</button></div>
                            <div class="id-preview-image"><img data-id-preview alt="Selected ID image preview" hidden><canvas data-id-outline aria-label="ID image with detected corners" role="img" hidden></canvas></div>
                        </div>
                        <p data-id-status role="status" aria-live="polite" class="id-upload-status">Select or capture a clear image of your ID.</p>
                        <div data-id-preview-actions><div data-id-actions class="id-upload-actions"><button type="button" data-id-camera-open class="id-upload-primary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 8h4l2-2h4l2 2h4v10H4z"/><circle cx="12" cy="13" r="3"/></svg><span data-id-camera-label>Use camera</span></button><label for="applicant-id" class="id-upload-secondary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L8 8m4-4 4 4M4 16v4h16v-4"/></svg><span data-id-file-label>Choose image</span></label><input id="applicant-id" type="file" accept="image/jpeg,image/png" class="sr-only"></div></div>
                    </section>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach (['first_name' => 'First name *', 'middle_name' => 'Middle name (optional)', 'last_name' => 'Last name *', 'suffix' => 'Suffix (optional)', 'birth_date' => 'Birth date *', 'sex' => 'Sex *'] as $ocrField => $label)
                            <label class="block text-sm font-semibold text-[#00274e]">{{ str_replace(' *', '', $label) }}@if(str_ends_with($label, ' *')) <span class="font-bold text-red-700" aria-hidden="true">*</span><span class="sr-only"> (required)</span>@endif<input data-ocr-field="{{ $ocrField }}" disabled @if(str_ends_with($label, ' *')) required @endif placeholder="Enter or check your ID details" type="{{ $label === 'Birth date *' ? 'date' : 'text' }}" class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 bg-white px-4 text-slate-800 disabled:cursor-not-allowed disabled:bg-slate-100"></label>
                        @endforeach
                    </div>
                </fieldset>

                <p data-id-type-error role="alert" tabindex="-1" hidden class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800"></p>
                <div class="mt-8 flex flex-wrap items-center justify-between gap-4 border-t border-slate-200 pt-6">
                    <div class="flex items-center gap-4"><a href="{{ route('home') }}" class="font-semibold !text-slate-600 hover:!text-[#125db2]">Back</a></div>
                    <button type="button" data-next-step="2" class="application-primary min-h-12 rounded-lg bg-[#125db2] px-6 font-semibold !text-white">Continue</button>
                </div>
                </section>
            </div>

            <section data-application-step="2" hidden class="rounded-xl border border-[#dce3ef] bg-white p-6 shadow-sm sm:p-8" aria-labelledby="contact-heading">
                <span class="text-xs font-bold uppercase tracking-wider text-[#125db2]">Step 2 of 4</span><h2 id="contact-heading" tabindex="-1" class="mt-2 text-2xl font-bold text-[#00274e]">Contact and livelihood</h2>
                <p class="mt-2 text-sm leading-6">Fields marked <span class="font-bold text-red-700" aria-hidden="true">*</span> are required.</p>
                <div class="mt-6 grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm font-semibold text-[#00274e]">Philippine mobile number <span class="font-bold text-red-700" aria-hidden="true">*</span><input name="mobile" type="tel" inputmode="numeric" placeholder="09123456789" maxlength="11" pattern="09[0-9]{9}" required class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 px-4"><span class="mt-1 block text-xs font-normal">11 digits, starting with 09.</span></label>
                    <label class="block text-sm font-semibold text-[#00274e]">Email <span class="font-bold text-red-700" aria-hidden="true">*</span><span class="sr-only"> (required)</span><input name="email" type="email" inputmode="email" autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="254" required class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 px-4"></label>
                    @foreach (['Municipality *', 'Barangay *', 'Sitio or street address *'] as $field)
                        <label class="block text-sm font-semibold text-[#00274e] {{ $field === 'Sitio or street address *' ? 'sm:col-span-2' : '' }}">{{ str_replace(' *', '', $field) }} <span class="font-bold text-red-700" aria-hidden="true">*</span><span class="sr-only"> (required)</span><input required data-label="{{ $field }}" maxlength="120" class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 px-4"></label>
                    @endforeach
                    <label class="block text-sm font-semibold text-[#00274e]">FishR / CFR control number<input name="fishr" autocomplete="off" autocapitalize="characters" maxlength="20" placeholder="CEB-01-A-2005-000001" aria-describedby="fishr-error" data-registration class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 px-4"><span id="fishr-error" role="alert" hidden class="mt-1 block text-xs font-normal text-red-700">Enter a complete CFR control number using the format shown.</span></label>
                    <label class="block text-sm font-semibold text-[#00274e]">RSBSA reference number<input name="rsbsa" inputmode="numeric" autocomplete="off" maxlength="19" placeholder="00-00-00-000-000000" aria-describedby="rsbsa-error" data-registration class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 px-4"><span id="rsbsa-error" role="alert" hidden class="mt-1 block text-xs font-normal text-red-700">Please complete the RSBSA reference number.</span></label>
                </div>
                <label class="mt-5 block text-sm font-semibold text-[#00274e]">Main fishing activity (if applicable)<select name="fishing_activity" data-fishing-activity class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 bg-white px-4"><option value="">Select an activity</option><option value="Fish capture">Fish capture</option><option value="Aquaculture">Aquaculture</option><option value="Gleaning">Gleaning</option><option value="Fish processing">Fish processing</option><option value="Fish vending">Fish vending</option><option value="Other">Other</option></select></label>
                <label data-activity-other-label hidden class="mt-4 block text-sm font-semibold text-[#00274e]">Please specify your activity<input name="fishing_activity_other" maxlength="120" class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 px-4"></label>
                <label class="mt-5 block text-sm font-semibold text-[#00274e]">Fishing or livelihood background <span class="font-bold text-red-700" aria-hidden="true">*</span><span class="sr-only"> (required)</span><textarea required data-livelihood rows="4" maxlength="2000" class="mt-2 block w-full rounded-lg border border-slate-300 p-3"></textarea></label>
                <label class="mt-5 block text-sm font-semibold text-[#00274e]">Reason for applying (optional)<textarea data-reason rows="5" maxlength="2000" aria-describedby="reason-counter" class="mt-2 block w-full rounded-lg border border-slate-300 p-3"></textarea></label><p id="reason-counter" class="mt-1 text-sm">0 / 300 words · 0 / 2,000 characters</p>
                <p data-validation role="alert" tabindex="-1" hidden class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800"></p>
                <div class="mt-8 flex justify-between gap-4 border-t border-slate-200 pt-6"><div class="flex flex-wrap items-center gap-4"><button type="button" data-next-step="1" class="min-h-12 rounded-lg border border-slate-300 px-5 font-semibold">Back</button><span class="text-sm text-slate-600">Step 2 of 4</span></div><button type="button" data-next-step="3" class="application-primary min-h-12 rounded-lg bg-[#125db2] px-6 font-semibold !text-white">Continue</button></div>
            </section>
            <section data-application-step="3" hidden class="rounded-xl border border-[#dce3ef] bg-white p-6 shadow-sm sm:p-8" aria-labelledby="documents-heading">
                <span class="text-xs font-bold uppercase tracking-wider text-[#125db2]">Step 3 of 4</span><h2 id="documents-heading" tabindex="-1" class="mt-2 text-2xl font-bold text-[#00274e]">Supporting documents</h2><p class="mt-2 text-sm">Upload your required photo and add other documents if available or applicable.</p>
                <div class="mt-6 space-y-3">
                    <div class="flex flex-col gap-4 rounded-xl border border-[#dce3ef] p-4 sm:flex-row sm:items-center sm:justify-between" data-document-row>
                        <div class="min-w-0">
                            <label for="applicant-photo" class="font-semibold text-[#00274e]">2×2 ID photo <span class="text-red-700" aria-hidden="true">*</span><span class="sr-only"> (required)</span></label>
                            <p id="applicant-photo-help" class="mt-1 text-sm">Use a white background and a photo taken within the last six months. JPG or PNG, up to 5 MB.</p>
                            <p data-file-name hidden class="mt-1 break-all text-sm"></p>
                        </div>
                        <div class="flex shrink-0 items-center gap-3"><label for="applicant-photo" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-lg border border-[#b9cbe1] px-4 text-sm font-semibold text-[#125db2]"><span data-file-action>Select photo</span></label><button type="button" data-remove-document hidden class="min-h-11 text-sm font-semibold text-red-700">Remove</button></div>
                        <input id="applicant-photo" type="file" required accept="image/jpeg,image/png" data-document data-photo data-document-name="2x2 ID photo" aria-describedby="applicant-photo-help" class="sr-only">
                    </div>
                    @foreach (['FishR registration proof', 'RSBSA registration proof', 'Barangay Certificate of Residency', 'Barangay Certificate of Fishing or Livelihood', 'Other association-specific document'] as $document)
                    <div class="flex flex-col gap-4 rounded-xl border border-[#dce3ef] p-4 sm:flex-row sm:items-center sm:justify-between" data-document-row>
                        <div class="flex min-w-0 items-start gap-3">
                            <span class="rounded-lg bg-blue-50 p-2 text-[#125db2]" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-6 w-6"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 21h-15a.75.75 0 0 1-.75-.75V3.75A.75.75 0 0 1 4.5 3h9.44a.75.75 0 0 1 .53.22l5.06 5.06a.75.75 0 0 1 .22.53v11.44a.75.75 0 0 1-.75.75Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M14.25 3.75V9h5.25M8.25 13.5h7.5m-7.5 3h7.5"/></svg></span>
                            <div class="min-w-0"><label for="document-{{ $loop->index }}" class="font-semibold text-[#00274e]">{{ $document }}</label>@if($document === 'Other association-specific document') <span class="text-sm text-slate-500">(optional)</span>@endif<p data-file-name class="mt-1 break-all text-sm">JPG, PNG or PDF · up to 5 MB</p></div>
                        </div>
                        <div class="flex shrink-0 items-center gap-3"><label for="document-{{ $loop->index }}" class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-lg border border-[#b9cbe1] px-4 text-sm font-semibold text-[#125db2]"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-5 w-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16.5V3.75m0 0L7.5 8.25M12 3.75l4.5 4.5M3.75 16.5v1.125a2.625 2.625 0 0 0 2.625 2.625h11.25a2.625 2.625 0 0 0 2.625-2.625V16.5"/></svg><span data-file-action>Select file</span></label><button type="button" data-remove-document hidden class="min-h-11 text-sm font-semibold text-red-700">Remove</button></div>
                        <input id="document-{{ $loop->index }}" type="file" accept=".pdf,image/jpeg,image/png" data-document data-document-name="{{ $document }}" class="sr-only">
                    </div>
                    @endforeach
                </div>
                <p data-document-error role="alert" hidden class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800"></p><div class="mt-8 flex justify-between gap-4 border-t border-slate-200 pt-6"><div class="flex flex-wrap items-center gap-4"><button type="button" data-next-step="2" class="min-h-12 rounded-lg border border-slate-300 px-5 font-semibold">Back</button><span class="text-sm text-slate-600">Step 3 of 4</span></div><button type="button" data-next-step="4" class="application-primary min-h-12 rounded-lg bg-[#125db2] px-6 font-semibold !text-white">Review</button></div>
            </section>
            <section data-application-step="4" hidden class="rounded-xl border border-[#dce3ef] bg-white p-6 shadow-sm sm:p-8" aria-labelledby="review-heading"><span class="text-xs font-bold uppercase tracking-wider text-[#125db2]">Step 4 of 4</span><h2 id="review-heading" tabindex="-1" class="mt-2 text-2xl font-bold text-[#00274e]">Review your application</h2><div data-review class="mt-5 space-y-2 text-sm"></div><div class="mt-6 flex flex-wrap items-center gap-2 text-sm"><input id="privacy-acknowledgement" type="checkbox" data-privacy-check><label for="privacy-acknowledgement">I have read the Privacy Notice and agree to the Terms of Use.</label><button type="button" data-privacy-open class="font-semibold text-[#125db2] underline">Read Privacy Notice and Terms</button></div><div class="mt-8 flex justify-between gap-4 border-t border-slate-200 pt-6"><div class="flex flex-wrap items-center gap-4"><button type="button" data-next-step="3" class="min-h-12 rounded-lg border border-slate-300 px-5 font-semibold">Back</button><span class="text-sm text-slate-600">Step 4 of 4</span></div><button type="button" data-normal-submit data-submission-url="{{ route('public.application.store') }}" disabled class="application-primary min-h-12 rounded-lg px-6 font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">Submit application</button>@if (config('app.env') === 'local')<button type="button" data-preview-submit hidden disabled class="application-primary min-h-12 rounded-lg bg-[#125db2] px-6 font-semibold !text-white disabled:cursor-not-allowed disabled:opacity-50">Submit application</button>@endif</div><p data-required-submit-note class="mt-3 text-sm text-slate-600">Complete all required fields and accept the Privacy Notice and Terms to submit.</p><p data-normal-submit-message role="status" aria-live="polite" class="mt-3 text-sm text-slate-700">Loading submission options…</p></section>

            <aside class="rounded-xl border border-[#dce3ef] bg-white p-6 shadow-sm lg:sticky lg:top-6" aria-labelledby="prepare-heading">
                <div class="flex items-center gap-3 border-b border-slate-200 pb-4"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-5 w-5 shrink-0 text-[#125db2]" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5.25H6.75A2.25 2.25 0 0 0 4.5 7.5v12A2.25 2.25 0 0 0 6.75 21h10.5a2.25 2.25 0 0 0 2.25-1.5v-12a2.25 2.25 0 0 0-2.25-2.25H15M9 5.25A2.25 2.25 0 0 1 11.25 3h1.5A2.25 2.25 0 0 1 15 5.25M9 5.25v1.5h6v-1.5M8.25 12h7.5m-7.5 3h7.5"/></svg><h2 id="prepare-heading" class="text-lg font-bold text-[#00274e]">Before you begin</h2></div>
                <ul class="mt-4 space-y-4 text-sm leading-6 text-slate-600">
                    <li class="flex items-start gap-3"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="mt-0.5 h-5 w-5 shrink-0 text-[#125db2]" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372c1.038 0 2.041-.168 2.979-.478a3 3 0 0 0-5.603-1.172M15 19.128v-.003c0-.462-.105-.9-.292-1.29M15 19.128v.159A12.318 12.318 0 0 1 9.375 20.25c-1.86 0-3.625-.41-5.21-1.142v-.11a5.21 5.21 0 0 1 9.737-2.576M12.75 7.5a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0ZM18.75 10.5a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z"/></svg><span>Have an accepted ID and your personal details ready. If adding an ID image, use a clear JPG or PNG up to 5 MB.</span></li>
                    <li class="flex items-start gap-3"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="mt-0.5 h-5 w-5 shrink-0 text-[#125db2]" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75A2.25 2.25 0 0 1 4.5 4.5h15a2.25 2.25 0 0 1 2.25 2.25v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75ZM6.75 9h10.5M6.75 12h7.5m-7.5 3h4.5"/></svg><span>Prepare your email, Philippine mobile number, address, and fishing or livelihood background.</span></li>
                    <li class="flex items-start gap-3"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="mt-0.5 h-5 w-5 shrink-0 text-[#125db2]" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 21h-15a.75.75 0 0 1-.75-.75V3.75A.75.75 0 0 1 4.5 3h9.44a.75.75 0 0 1 .53.22l5.06 5.06a.75.75 0 0 1 .22.53v11.44a.75.75 0 0 1-.75.75ZM14.25 3.75V9h5.25M8.25 13.5h7.5m-7.5 3h7.5"/></svg><span>Have your FishR or RSBSA number and supporting documents ready, if available. Documents can be JPG, PNG, or PDF, up to 5 MB each.</span></li>
                </ul>
                <button type="button" data-application-next-open class="mt-5 min-h-11 font-semibold text-[#125db2] underline underline-offset-4">Application guide</button>
                <p class="mt-5 border-t border-slate-200 pt-4 text-sm leading-6">SAAD assistance requires a separate assessment.</p>
            </aside>
        </div>
    </div>
</div>

<dialog id="application-next-dialog" aria-labelledby="application-next-heading" class="m-auto max-h-[90vh] w-[min(90vw,36rem)] overflow-y-auto rounded-xl border border-slate-200 bg-white p-7 shadow-2xl backdrop:bg-[#00274e]/60">
    <h2 id="application-next-heading" class="text-xl font-bold text-[#00274e]">Application guide</h2>
    <section class="mt-5" aria-labelledby="application-before-heading">
        <h3 id="application-before-heading" class="font-bold text-[#00274e]">1. Before applying</h3>
        <ul class="mt-2 list-disc space-y-2 pl-5 text-sm leading-6 text-slate-700">
            <li>Prepare an accepted ID, your personal details, Philippine mobile number, address, and livelihood background.</li>
            <li>Have your FishR or RSBSA number and any relevant supporting documents ready, if available. The responsible office can confirm which documents are needed.</li>
        </ul>
    </section>
    <section class="mt-5" aria-labelledby="application-during-heading">
        <h3 id="application-during-heading" class="font-bold text-[#00274e]">2. During the application</h3>
        <ol class="mt-2 list-decimal space-y-2 pl-5 text-sm leading-6 text-slate-700">
            <li>Select your ID type and check any details suggested from your ID image. You can correct them.</li>
            <li>Enter your contact, address, and livelihood details. Add registration numbers and supporting documents if available.</li>
            <li>Review your information and read the Privacy Notice and Terms of Use.</li>
        </ol>
    </section>
    <section class="mt-5" aria-labelledby="application-after-heading">
        <h3 id="application-after-heading" class="font-bold text-[#00274e]">3. After applying</h3>
        <ul class="mt-2 list-disc space-y-2 pl-5 text-sm leading-6 text-slate-700">
            <li>An authorized officer may review your information and contact you if more details or registration assistance are needed.</li>
            <li>The association may review your membership request. Joining an association does not automatically grant SAAD assistance; that requires a separate assessment.</li>
        </ul>
    </section>
    <form method="dialog" class="mt-6"><button class="min-h-11 rounded-lg bg-[#125db2] px-5 font-semibold text-white">Close</button></form>
</dialog>
<dialog id="submission-confirm-dialog" aria-labelledby="submission-confirm-heading" class="m-auto w-[min(90vw,30rem)] rounded-xl border border-slate-200 bg-white p-7 shadow-2xl backdrop:bg-[#00274e]/60">
    <h2 id="submission-confirm-heading" class="text-xl font-bold text-[#00274e]">Confirm application</h2>
    <p class="mt-3 text-sm leading-6 text-slate-700">Please review your details before confirming your application.</p>
    <div class="mt-6 flex flex-wrap justify-end gap-3"><button type="button" data-confirm-back class="min-h-11 rounded-lg border border-slate-300 px-5 font-semibold">Back</button><button type="button" data-confirm-submission class="min-h-11 rounded-lg bg-[#125db2] px-5 font-semibold !text-white">Confirm submission</button></div>
</dialog>
<dialog id="submission-receipt-dialog" aria-labelledby="submission-receipt-heading" class="m-auto max-h-[90vh] w-[min(90vw,30rem)] overflow-y-auto rounded-xl border border-slate-200 bg-white p-7 shadow-2xl backdrop:bg-[#00274e]/60">
    <p class="text-xs font-bold uppercase tracking-wider text-[#125db2]">Membership application</p>
    <h2 id="submission-receipt-heading" class="mt-2 text-xl font-bold text-[#00274e]">Application received</h2>
    <p class="mt-3 text-sm leading-6 text-slate-700">Save both details below. You will need them to view your application.</p>
    @include('public.application-receipt-details', ['receiptPrefix' => ''])
    <p class="mt-3 text-sm text-slate-600">Keep your access code private. It cannot be shown again.</p>
    <button type="button" data-copy-receipt class="mt-3 min-h-11 font-semibold text-[#125db2] underline underline-offset-4">Copy tracking details</button><span data-copy-receipt-message role="status" class="ml-2 text-sm text-slate-600"></span>
    <div class="mt-6 flex flex-wrap gap-3"><a data-receipt-track href="{{ route('public.application.tracking') }}" class="inline-flex min-h-11 items-center rounded-lg bg-[#125db2] px-5 font-semibold !text-white">Track your application</a><button type="button" data-receipt-close class="min-h-11 rounded-lg border border-slate-300 px-5 font-semibold">Close</button></div>
</dialog>
@if (config('app.env') === 'local')
<dialog id="test-submit-dialog" aria-labelledby="test-submit-heading" class="m-auto w-[min(90vw,30rem)] rounded-xl border border-slate-200 bg-white p-7 shadow-2xl backdrop:bg-[#00274e]/60">
    <h2 id="test-submit-heading" class="text-xl font-bold text-[#00274e]">Confirm application</h2>
    <p class="mt-3 text-sm leading-6 text-slate-700">This is a simulated submission for development testing. No application will be sent.</p>
    <p data-test-preview-error role="alert" class="mt-2 text-sm text-red-700"></p>
    <div class="mt-6 flex flex-wrap justify-end gap-3"><button type="button" data-test-submit-back class="min-h-11 rounded-lg border border-slate-300 px-5 font-semibold">Back</button><button type="button" data-test-confirm class="min-h-11 rounded-lg bg-[#125db2] px-5 font-semibold !text-white">Confirm submission</button></div>
</dialog>
<dialog id="test-receipt-dialog" aria-labelledby="test-receipt-heading" class="m-auto max-h-[90vh] w-[min(90vw,30rem)] overflow-y-auto rounded-xl border border-slate-200 bg-white p-7 shadow-2xl backdrop:bg-[#00274e]/60">
    <p class="text-xs font-bold uppercase tracking-wider text-[#125db2]">Membership application</p>
    <h2 id="test-receipt-heading" class="mt-2 text-xl font-bold text-[#00274e]">Application receipt</h2>
    @include('public.application-receipt-details', ['receiptPrefix' => 'test-'])
    <button type="button" data-test-copy-receipt class="mt-3 min-h-11 font-semibold text-[#125db2] underline underline-offset-4">Copy tracking details</button><span data-test-copy-message role="status" class="ml-2 text-sm text-slate-600"></span>
    <div class="mt-6 flex flex-wrap gap-3"><a data-receipt-track href="{{ route('public.application.tracking') }}" class="inline-flex min-h-11 items-center rounded-lg bg-[#125db2] px-5 font-semibold !text-white">Track your application</a><button type="button" data-receipt-close class="min-h-11 rounded-lg border border-slate-300 px-5 font-semibold">Close</button></div>
</dialog>
@endif
<dialog id="receipt-close-confirmation" aria-labelledby="receipt-close-heading" aria-describedby="receipt-close-description" class="m-auto w-[min(90vw,28rem)] rounded-xl border border-slate-200 bg-white p-6 shadow-2xl backdrop:bg-[#00274e]/60 sm:p-7">
    <h2 id="receipt-close-heading" class="text-xl font-bold text-[#00274e]">Have you saved your receipt?</h2>
    <p id="receipt-close-description" class="mt-3 text-sm leading-6 text-slate-700">Before leaving, take a screenshot or copy your tracking number and private access code. You need both to view your application, and your access code cannot be shown again.</p>
    <div class="mt-6 flex flex-wrap justify-end gap-3"><button type="button" data-receipt-keep class="min-h-11 rounded-lg border border-slate-300 px-5 font-semibold text-[#00274e]">Go back</button><button type="button" data-receipt-confirm-close class="min-h-11 rounded-lg bg-[#125db2] px-5 font-semibold !text-white">I’ve saved it</button></div>
</dialog>
<div data-application-toast role="alert" aria-live="assertive" hidden class="fixed bottom-4 left-4 right-4 z-50 mx-auto max-w-sm rounded-xl border border-red-200 bg-white px-4 py-3 text-sm font-medium text-red-800 shadow-lg sm:left-auto"></div>
@include('public.application-privacy')
@vite('resources/js/id-processor.js')
<script src="{{ asset('js/id-capture.js') }}" defer></script>
@if (config('app.env') === 'local')<script src="{{ asset('js/development-application-preview.js') }}" defer></script>@endif
<script src="{{ asset('js/application-receipt.js') }}" defer></script>
<script src="{{ asset('js/public-application.js') }}" defer></script>
<script src="{{ asset('js/application-validation.js') }}" defer></script>
<script src="{{ asset('js/membership-submission.js') }}" defer></script>
@endsection
