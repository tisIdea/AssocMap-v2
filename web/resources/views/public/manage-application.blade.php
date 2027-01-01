@extends('layouts.public')
@push('styles') @vite('resources/css/membership-flow.css') @endpush
@php
    $requirements = \App\Support\PublicApplicationRequirements::class;
    $record = $record ?? null;
    $challenge = $challenge ?? null;
    $action = $grant['action'] ?? $challenge['action'] ?? 'receipt';
    $purpose = ['correct'=>'correct and resubmit your application','withdraw'=>'withdraw your application','receipt'=>'recover your tracking number'][$action];
    $title = isset($finished) ? ($receipt ? 'Tracking Number Recovered' : 'Application Withdrawn')
        : ($challenge ? 'Verify Your Email' : match ($action) {
            'correct' => 'Correct and Resubmit Application', 'withdraw' => 'Withdraw Application',
            default => 'Recover Tracking Number',
        });
@endphp
@section('title', $title.' · AssocMap')
@section('content')
<div class="self-service mx-auto max-w-xl px-4 py-6 sm:px-6">
    <a class="self-link" href="{{ route('public.application.tracking') }}">← Back to Track Application</a>
    <x-membership-hero :title="$title" />
    @if(session('status'))<p class="self-status" role="status">{{ session('status') }}</p>@endif
    @if($errors->any())
        <ul class="self-error" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    <section class="self-service-panel">
        @if(isset($finished))
            @if($receipt)
                <p>Save this replacement now. Your previous tracking number no longer works. We’ll also email you the new number.</p>
                <strong class="select-all break-all">{{ $receipt }}</strong>
            @else
                <p>Application withdrawn. A new application starts at zero attendance when intake is open.</p>
            @endif
            <a class="public-button public-button-primary" href="{{ route('public.application.tracking') }}">Track Application</a>
        @elseif($challenge)
            <p>Verify your email to {{ $purpose }}. @if($action === 'receipt')If your details match, check your registered email.@else Check the email you used to apply.@endif The code expires in 10 minutes.</p>
            <form method="post" action="{{ route('applicant.confirm') }}" class="grid gap-4">
                @csrf
                <input type="hidden" name="version" value="{{ $challenge['version'] }}">
                <label>Eight-digit email code<input name="code" inputmode="numeric" autocomplete="one-time-code" required pattern="[0-9]{8}" maxlength="8"></label>
                <button class="public-button public-button-primary">Verify Code</button>
            </form>
        @elseif(!$record)
            <p>Enter the details you used when submitting your application. We will send a verification code to your registered email.</p>
            <form class="grid gap-4" method="post" action="{{ route('applicant.send') }}">
                @csrf
                @foreach(['email'=>['Application Email','email'],'last_name'=>['Last Name','text'],'birth_date'=>['Date of Birth','date']] as $key=>[$label,$type])
                    <label>{{ $label }}<input required name="{{ $key }}" type="{{ $type }}" value="{{ old($key) }}"></label>
                @endforeach
                <label>Association Name (optional)<input name="association" maxlength="255" value="{{ old('association') }}"></label>
                <p>Leave this blank to recover your latest matching application.</p>
                <button class="public-button public-button-primary">Send Verification Code</button>
            </form>
        @else
            <p class="break-words"><strong>{{ $associationName }}</strong><br>{{ $record->tracking_number }} · {{ ucfirst($record->status) }}</p>
            @if ($action === 'correct')
                <p class="rounded-lg bg-amber-50 p-3 text-amber-900"><strong>Field Officer’s correction request</strong><br>{{ $record->correction_reason }}</p>
                <p>Keep attending qualifying meetings. Your attendance stays with this application.</p>
                <p>Your application email cannot be changed. Contact your assigned Field Officer if you lose access.</p>
                @if($details)
                    <form method="post" enctype="multipart/form-data" class="grid gap-4" action="{{ route('applicant.correct') }}">
                        @csrf
                        <input type="hidden" name="version" value="{{ $grant['version'] }}">
                        <fieldset class="grid gap-3">
                            <legend class="font-semibold">Original applicant</legend>
                            <p>Correct only your own details. The Field Officer must confirm the same person before any change takes effect. Until then use the original details to verify your email.</p>
                            @foreach(['first_name'=>'First name','middle_name'=>'Middle name','last_name'=>'Last name','suffix'=>'Suffix','birth_date'=>'Date of birth'] as $key=>$label)
                                <label>{{ $label }}<input name="identity[{{ $key }}]" type="{{ $key==='birth_date'?'date':'text' }}" value="{{ old('identity.'.$key, isset($details['pending_identity']) ? $details['pending_identity'][$key] : $record->$key) }}" @required(in_array($key,['first_name','last_name','birth_date']))></label>
                            @endforeach
                        </fieldset>
                        @foreach(['mobile'=>'Mobile number','address'=>'Address','livelihood'=>'Livelihood','reason'=>'Reason for joining','fishing_activity_other'=>'Other fishing activity'] as $key=>$label)
                            <label>{{ $label }}<input name="{{ $key }}" value="{{ old($key, $details[$key] ?? '') }}" @required(in_array($key,['mobile','address','livelihood']))></label>
                        @endforeach
                        <label>Barangay<select name="barangay_id">@foreach($barangays as $id=>$name)<option value="{{ $id }}" @selected($id == old('barangay_id', $details['barangay_id']))>{{ $name }}</option>@endforeach</select></label>
                        @foreach(['sex'=>['Sex',array_values(\App\Services\MembershipDemographics::SEX_OPTIONS)],'fishing_activity'=>['Fishing activity',['',...$requirements::FISHING_ACTIVITIES]],'id_type'=>['Replacement ID type',array_keys($requirements::VALID_IDS)]] as $key=>[$label,$choices])
                            <label>{{ $label }}<select name="{{ $key }}">@foreach($choices as $choice)<option @selected($choice === old($key, $details[$key] ?? ''))>{{ $choice }}</option>@endforeach</select></label>
                        @endforeach
                        <p>Replace only the files that need correction. Upload both sides again when replacing the ID front. Use JPG or PNG up to 5 MB. Certificates also accept PDF.</p>
                        @foreach(['id_front'=>'ID front','id_back'=>'ID back','photo'=>'2×2 photo','residency'=>'Residency certificate','certificate'=>'Livelihood certificate'] as $key=>$label)
                            <label class="min-w-0">{{ $label }}<input type="file" name="{{ $key }}"></label>
                        @endforeach
                        <label class="self-check"><input type="checkbox" name="same_person" required> These corrections and documents are for the original applicant.</label>
                        <button class="public-button public-button-primary">Resubmit for Verification</button>
                    </form>
                @else
                        <p role="alert">Your saved details are unavailable. Contact your Field Officer before resubmitting.</p>
                @endif
            @elseif ($action === 'withdraw')
                <button type="button" data-open-withdrawal class="public-button action-danger-outline">Review Withdrawal</button>
                <dialog data-withdrawal aria-labelledby="withdraw-title" aria-describedby="withdraw-description">
                    <div class="self-service-panel">
                        <h2 id="withdraw-title">Withdraw Application?</h2>
                        <p id="withdraw-description">Withdrawing will close your current application. If you apply again, your attendance progress will start from zero. This action cannot be undone.</p>
                        <button type="submit" form="cancel-action" autofocus class="public-button public-button-light">Keep Application</button>
                        <form method="post" action="{{ route('applicant.act') }}">
                            @csrf
                            <input type="hidden" name="version" value="{{ $grant['version'] }}">
                            <input type="hidden" name="action" value="withdraw">
                            <button name="confirm" value="1" class="public-button action-danger">Confirm Withdrawal</button>
                        </form>
                    </div>
                </dialog>
            @else
                <p>Your previous tracking number will no longer work after recovery. Your application and attendance records will remain unchanged.</p>
                <p>Your assigned Field Officer can view saved tracking numbers. Each view is recorded.</p>
                <form class="grid gap-4" method="post" action="{{ route('applicant.act') }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $grant['version'] }}">
                    <input type="hidden" name="action" value="receipt">
                    <label class="self-check"><input type="checkbox" name="confirm" required> I want to replace my tracking number.</label>
                    <button class="public-button public-button-primary">Replace Tracking Number</button>
                </form>
            @endif
        @endif
        @if(!isset($finished) && ($challenge || $record))
            <div class="self-service-actions">
                @if($challenge)
                    <form method="post" action="{{ route('applicant.resend') }}">
                        @csrf
                        <input type="hidden" name="version" value="{{ $challenge['version'] }}">
                        <button type="submit" class="public-button public-button-light">Resend Code</button>
                    </form>
                @endif
                <form id="cancel-action" method="post" action="{{ route('applicant.cancel') }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $challenge['version'] ?? $grant['version'] }}">
                    <button type="submit" class="public-button public-button-light">Cancel</button>
                </form>
            </div>
        @endif
    </section>
</div>
<script src="{{ asset('js/applicant-actions.js') }}" defer></script>
@endsection
