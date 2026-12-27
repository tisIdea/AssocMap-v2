@extends('layouts.public')
@section('title', 'Manage application')
@section('content')
@php
    $input='mt-1 block min-h-11 w-full min-w-0 rounded-lg border border-slate-400 bg-white px-3';
    $button='min-h-11 rounded-lg bg-blue-800 px-4 py-2 font-semibold text-white';
    $requirements=\App\Support\PublicApplicationRequirements::class;
@endphp
<main class="mx-auto max-w-xl space-y-5 px-4 py-8 text-slate-800">
    <a class="font-semibold text-blue-800 underline" href="{{ route('public.application.tracking') }}">Back to tracking</a>
    <h1 class="text-2xl font-bold">Manage application</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @foreach($errors->all() as $error)<p role="alert" class="text-red-800">{{ $error }}</p>@endforeach
    @if(isset($finished))
        @if($receipt)
            <p>Save this replacement now. Your previous tracking number no longer works.</p>
            <strong class="block break-all">{{ $receipt }}</strong>
        @else
            <p>Application withdrawn. A new application starts at zero attendance when intake is open.</p>
        @endif
    @elseif(!$record)
        @if(session()->has('applicant_code'))
            <form class="grid gap-3" method="post" action="{{ route('applicant.confirm') }}">
                @csrf
                <label>Eight-digit email code<input class="{{ $input }}" required name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="8"></label>
                <button class="{{ $button }}">Verify code</button>
            </form>
        @endif
        <form class="grid gap-3" method="post" action="{{ route('applicant.send') }}">
            @csrf
            <p>Use the details on your latest application. We will send a verification code to the email you provided.</p>
            @foreach(['email'=>['Application email','email'],'last_name'=>['Last name','text'],'birth_date'=>['Date of birth','date']] as $key=>[$label,$type])
                <label>{{ $label }}<input class="{{ $input }}" type="{{ $type }}" required name="{{ $key }}"></label>
            @endforeach
            <label>Association name (optional)<input class="{{ $input }}" name="association" maxlength="255"></label>
            <p>Leave this blank to manage your latest application across all associations.</p>
            <button class="{{ $button }}">Send verification code</button>
        </form>
    @else
        <p class="break-words">{{ $associationName }}</p>
        <p>{{ $record->tracking_number }} · {{ ucfirst($record->status) }}</p>
        @if($record->status==='returned')
            <p class="rounded-lg bg-amber-50 p-3">{{ $record->correction_reason }}</p>
            <p>Keep attending meetings. Your existing attendance stays with this application. For a different person, withdraw and apply separately.</p>
            @if($details)
            <form method="post" enctype="multipart/form-data" class="grid gap-4" action="{{ route('applicant.correct') }}">
                @csrf
                <input type="hidden" name="version" value="{{ $grant['version'] }}">
                <fieldset class="grid gap-3">
                    <legend class="font-semibold">Original applicant</legend>
                    <p>Correct only your own details. The Field Officer must confirm the same person before any change takes effect. Until then use the original details to verify your email.</p>
                    @foreach(['first_name'=>'First name','middle_name'=>'Middle name','last_name'=>'Last name','suffix'=>'Suffix','birth_date'=>'Date of birth'] as $key=>$label)
                        <label>{{ $label }}<input class="{{ $input }}" name="identity[{{ $key }}]" type="{{ $key==='birth_date'?'date':'text' }}" value="{{ isset($details['pending_identity']) ? $details['pending_identity'][$key] : $record->$key }}" @required(in_array($key,['first_name','last_name','birth_date']))></label>
                    @endforeach
                </fieldset>
                @foreach(['mobile'=>'Mobile number','address'=>'Address','livelihood'=>'Livelihood','reason'=>'Reason for joining','fishing_activity_other'=>'Other fishing activity'] as $key=>$label)
                    <label>{{ $label }}<input class="{{ $input }}" name="{{ $key }}" value="{{ $details[$key]??'' }}" @required(in_array($key,['mobile','address','livelihood']))></label>
                @endforeach
                <label>Barangay<select class="{{ $input }}" name="barangay_id">@foreach($barangays as $id=>$name)<option value="{{ $id }}" @selected($id==$details['barangay_id'])>{{ $name }}</option>@endforeach</select></label>
                @foreach(['sex'=>['Sex',array_values(\App\Services\MembershipDemographics::SEX_OPTIONS)],'fishing_activity'=>['Fishing activity',['',...$requirements::FISHING_ACTIVITIES]],'id_type'=>['Replacement ID type',array_keys($requirements::VALID_IDS)]] as $key=>[$label,$choices])
                    <label>{{ $label }}<select class="{{ $input }}" name="{{ $key }}">@foreach($choices as $choice)<option @selected($choice===($details[$key]??''))>{{ $choice }}</option>@endforeach</select></label>
                @endforeach
                <p>Replace only the files that need correction. Upload both sides again when replacing the ID front. Use JPG or PNG up to 5 MB. Certificates also accept PDF.</p>
                @foreach(['id_front'=>'ID front','id_back'=>'ID back','photo'=>'2×2 photo','residency'=>'Residency certificate','certificate'=>'Livelihood certificate'] as $key=>$label)
                    <label class="min-w-0">{{ $label }}<input class="block w-full" type="file" name="{{ $key }}"></label>
                @endforeach
                <label><input type="checkbox" name="same_person" required> These corrections and documents are for the original applicant.</label>
                <button class="{{ $button }}">Resubmit for verification</button>
            </form>
            @else
                <p role="alert">Your saved details are unavailable. Contact your Field Officer before resubmitting.</p>
            @endif
        @endif
        @foreach(['receipt'=>'Replace tracking number','withdraw'=>'Withdraw application'] as $action=>$label)
            @continue($action==='withdraw' && $record->decided_at)
            <form class="grid gap-3 border-t pt-4" method="post" action="{{ route('applicant.act') }}">
                @csrf
                <input type="hidden" name="version" value="{{ $grant['version'] }}">
                <label><input type="checkbox" name="confirm" required> {{ $action==='receipt'?'Invalidate my previous receipt.':'Close this application. Future applications start at zero.' }}</label>
                <button class="{{ $button }}" name="action" value="{{ $action }}">{{ $label }}</button>
            </form>
        @endforeach
    @endif
</main>
@endsection
