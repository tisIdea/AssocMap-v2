@extends('layouts.field-officer')
@section('title', 'Review membership application')
@push('styles') @vite('resources/css/membership-flow.css') @endpush
@section('content')
    @php
        $date = fn ($instant) => $instant ? \Illuminate\Support\Carbon::parse($instant)->tz('Asia/Manila')->format('M j, Y, g:i A') : 'Not recorded';
        $age = $record->submitted_at && $record->birth_date
            ? \Illuminate\Support\Carbon::parse($record->birth_date, 'Asia/Manila')->diff(\Illuminate\Support\Carbon::parse($record->submitted_at)->tz('Asia/Manila'))->y
            : null;
    @endphp
    <div data-application-review class="membership-workspace mx-auto w-full max-w-[960px] break-words">
    <x-membership-hero :title="$record->full_name" :description="$record->association_name">
        <a href="{{ route('field-officer.workspace.member-applications', ['association' => $record->association_id]) }}">Back to applications</a>
    </x-membership-hero>
    @if ($record->tracking_number)<p>{{ $record->tracking_number }}</p>@endif
    <x-admin.feedback />
    <section class="workspace-card admin-record-panel" aria-label="Application progress">
        <p class="font-semibold">{{ match ($record->status) {
            'submitted' => 'Submitted · Awaiting verification',
            'verified' => $record->attendance_pending ? 'Verified - Pending Finalization' : ($record->attendance_streak >= 3 ? 'Verified - Attendance complete' : 'Verified - Waiting for qualifying attendance'),
            'approved' => $record->acceptance_method === 'automatic' ? 'Approved automatically' : 'Approved',
            default => ucfirst($record->status),
        } }}</p>
        <p>Submitted: {{ $date($record->submitted_at) }} (Philippine time)</p>
        <p>Consent recorded: {{ $date($record->consented_at) }}</p>
        @if ($record->verified_at)<p>Verified: {{ $date($record->verified_at) }}</p>@endif
        @if ($record->decided_at)<p>Decision recorded: {{ $date($record->decided_at) }}</p>@endif
        @if ($record->status === 'declined' && $record->decline_reason)<p>Reason for declining: {{ $record->decline_reason }}</p>@endif
        <p class="mt-2 rounded-lg bg-[#edf2fa] p-4 font-semibold">{{ min($record->attendance_streak, 3) }} of 3 consecutive qualifying meetings</p>
        @if ($record->attendance_pending && $record->status === 'submitted')<p>Pending Finalization</p>@endif
    </section>
    <div class="grid gap-6 md:grid-cols-2">
    <section class="workspace-card admin-record-panel">
        <h2 class="mb-3 border-b border-slate-200 pb-2 !text-base">Identity and residence</h2>
        @if ($details === null)<p role="alert">The saved application details could not be read. Contact the administrator.</p>@endif
        <p>Birth date: {{ $record->birth_date }}</p>
        <p>Age at submission: {{ $age ?? 'Not recorded' }}</p>
        <p>Sex: {{ $details['sex'] ?? 'Not recorded' }}</p>
        <p>Valid ID: {{ $details['id_type'] ?? 'Not available' }}</p>
        <p>Residence: {{ $details['address'] ?? 'Not available' }}, {{ $details['barangay'] ?? '' }}, {{ $details['municipality'] ?? '' }}</p>
    </section>
    <section class="workspace-card admin-record-panel">
        <h2 class="mb-3 border-b border-slate-200 pb-2 !text-base">Contact and livelihood</h2>
        <p>Email: {{ $record->contact_email }} &middot; Mobile: {{ $record->contact_number }}</p>
        <p>Livelihood: {{ $details['livelihood'] ?? 'Not available' }}</p>
        <p>Fishing activity: {{ ($details['fishing_activity'] ?? '') === 'Other' ? ($details['fishing_activity_other'] ?? 'Other') : ($details['fishing_activity'] ?? 'Not recorded') }}</p>
        <p class="whitespace-pre-wrap">Reason for applying: {{ $details['reason'] ?? 'Not provided' }}</p>
        @if ($record->fishr_number)<p>FishR: {{ $record->fishr_number }}</p>@endif
        @if ($record->rsbsa_number)<p>RSBSA: {{ $record->rsbsa_number }}</p>@endif
        <p><a href="tel:{{ $record->contact_number }}">Call applicant</a> &middot; <a href="mailto:{{ $record->contact_email }}">Email applicant</a></p>
    </section>
    </div>
    <section class="workspace-card admin-record-panel">
        <h2>Supporting documents</h2>
        <ul>
            @forelse ($documents ?? [] as $index => $document)
                @php($url = route('membership-applications.document', [$record->id, $index]))
                <li class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 py-3">
                    <div class="min-w-0">
                        <strong>{{ $document['type'] ?? 'Supporting document' }}</strong>
                        <p class="text-sm text-slate-600">{{ $document['name'] ?? '' }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-4">
                        <a href="{{ $url }}?preview=1" target="_blank" rel="noopener noreferrer" class="workspace-button workspace-button-secondary">Preview<span class="sr-only"> {{ $document['type'] ?? 'document' }} in a new tab</span></a>
                        <a href="{{ $url }}" download>Download<span class="sr-only"> {{ $document['type'] ?? 'document' }}</span></a>
                    </div>
                </li>
            @empty
                <li>{{ $documents === null ? 'The document list could not be read. Contact the administrator.' : 'No documents are available for this record.' }}</li>
            @endforelse
        </ul>
    </section>
    <section class="workspace-card admin-record-panel">
        <h2>Verification</h2>
        @if ($record->membership_overlap)
            <p class="admin-form-alert" role="alert">{{ \App\Services\MembershipEligibility::OVERLAP }}</p>
        @elseif ($record->identity_update_required)
            <p class="admin-form-alert" role="alert">A roster record may match. Distinct identity review requires the membership policy database update. Contact the administrator.</p>
        @elseif ($record->status === 'submitted' || ($record->status === 'verified' && $record->distinct_identity_review_needed))
            <form method="POST" action="{{ route('membership-applications.verify', $record->id) }}" class="admin-project-form" data-verification-form>
                @csrf
                <input type="hidden" name="revision" value="{{ $record->revision }}">
                <p>Check the identity, residence and supporting documents. FishR and RSBSA numbers are optional.</p>
                @if (!empty($details['pending_identity']))
                    <h3>Applicant's requested identity correction</h3>
                    @foreach($details['pending_identity'] as $key=>$value)
                        @if($value !== $record->$key)
                            <p class="break-words">{{ ucfirst(str_replace('_',' ',$key)) }} from {{ $record->$key ?? 'blank' }} to {{ $value ?? 'blank' }}</p>
                        @endif
                    @endforeach
                    <label><input type="checkbox" name="same_identity_reviewed" value="1" required>
                        I checked the evidence and confirmed this is the original applicant. A different person must apply separately.
                    </label>
                @else
                    <details>
                        <summary>Correct name formatting</summary>
                        <p>Use only for capitalization, spacing or punctuation. Return identity changes to the applicant.</p>
                        @foreach(['first_name'=>'First name','middle_name'=>'Middle name','last_name'=>'Last name','suffix'=>'Suffix'] as $field=>$label)
                            <label class="block">{{ $label }}<input class="block w-full rounded border p-2" name="format[{{ $field }}]" value="{{ $record->$field }}"></label>
                        @endforeach
                        <label>Reason for formatting change<input class="block w-full rounded border p-2" name="format_reason" maxlength="500"></label>
                    </details>
                @endif
                <x-admin.project-field id="review-fishr" name="fishr_number" label="FishR number" :value="$record->fishr_number" maxlength="100" />
                <x-admin.project-field id="review-rsbsa" name="rsbsa_number" label="RSBSA number" :value="$record->rsbsa_number" maxlength="100" />
                @if ($record->distinct_identity_review_needed)
                    <p id="distinct-identity-help">A roster record may match. Check the supporting records with a System Administrator if the record is outside your assigned scope.</p>
                    <label>
                        <input type="checkbox" name="distinct_identity_reviewed" value="1" required aria-describedby="distinct-identity-help">
                        I checked the records and confirmed this is a different person.
                    </label>
                @endif
                <button type="button" class="workspace-button" data-user-open="verify-application">Verify application</button>
                <dialog class="admin-area-dialog" id="verify-application" aria-labelledby="verification-title">
                    <div class="admin-area-dialog-body">
                        <h2 id="verification-title">Verify {{ $record->full_name }}?</h2>
                        <p>Verification triggers automatic approval if all three consecutive qualifying meetings and identity requirements are satisfied.</p>
                        <label class="my-4 flex items-start gap-2">
                            <input type="checkbox" name="verified" value="1" required>
                            I checked this applicant's identity, residence and supporting documents.
                        </label>
                        <div class="flex flex-wrap gap-3">
                            <button type="button" class="workspace-button workspace-button-secondary" data-user-close>Cancel</button>
                            <button type="submit" class="workspace-button">Confirm verification</button>
                        </div>
                    </div>
                </dialog>
            </form>
        @else
            <p>No further verification is required.</p>
        @endif
        @if(in_array($record->status,['submitted','verified'],true))
            <form class="admin-project-form mt-4" method="post" action="{{ route('membership-applications.review-decision',$record) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $record->revision }}">
                <label>Reason for return or decline
                    <textarea class="block w-full rounded-lg border p-2" required name="decline_reason" maxlength="2000"></textarea>
                </label>
                <p>Returned applicants can read the reason. Decline only for ineligibility. A decline closes this application.</p>
                <div class="flex flex-wrap gap-3">
                    <button class="workspace-button" name="decision" value="returned">Return for correction</button>
                    <button class="workspace-button workspace-button-secondary" name="decision" value="declined">Decline application</button>
                </div>
            </form>
        @elseif($record->status==='returned')
            <p>Waiting for corrections. {{ $record->correction_reason }}</p>
        @endif
    </section>
    </div>
@endsection
