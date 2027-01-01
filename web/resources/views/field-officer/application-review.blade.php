@extends('layouts.field-officer')
@section('title', 'Review membership application')
@push('styles') @vite('resources/css/membership-flow.css') @endpush
@section('content')
    @php
        $date = fn ($instant) => $instant ? \Illuminate\Support\Carbon::parse($instant)->tz('Asia/Manila')->format('M j, Y, g:i A') : 'Not recorded';
        $residence = implode(', ', array_filter([$details['address'] ?? null, $details['barangay'] ?? null, $details['municipality'] ?? null], 'filled'));
        $age = $record->submitted_at && $record->birth_date
            ? \Illuminate\Support\Carbon::parse($record->birth_date, 'Asia/Manila')->diff(\Illuminate\Support\Carbon::parse($record->submitted_at)->tz('Asia/Manila'))->y
            : null;
    @endphp
    <x-admin.page-header :title="$record->full_name" :description="$record->association_name"
        :back="route('field-officer.workspace.member-applications', ['association' => $record->association_id])" back-label="Back to applications">
        <x-admin.status :active="$record->status === 'approved'">{{ match ($record->status) {
            'submitted' => 'Submitted · Awaiting verification',
            'verified' => $record->attendance_pending ? 'Verified - Pending Finalization' : ($record->attendance_streak >= 3 ? 'Verified - Attendance complete' : 'Verified - Waiting for qualifying attendance'),
            'approved' => $record->acceptance_method === 'automatic' ? 'Approved automatically' : 'Approved',
            default => ucfirst($record->status),
        } }}</x-admin.status>
    </x-admin.page-header>
    <x-admin.feedback />
    <div data-application-review class="admin-record-sections">
    <section class="workspace-card admin-record-panel" aria-labelledby="application-progress">
        <div class="admin-record-panel-heading">
            <div class="min-w-0">
                <h2 id="application-progress">Application progress</h2>
                <p>Application reference: {{ $record->tracking_number ?? 'Not recorded' }}</p>
            </div>
            @include('field-officer.tracking-numbers-button', ['applicant' => $record])
        </div>
        <dl class="membership-facts">
            <div><dt>Submitted (Philippine time)</dt><dd>{{ $date($record->submitted_at) }}</dd></div>
            <div><dt>Consent recorded</dt><dd>{{ $date($record->consented_at) }}</dd></div>
            <div>
                <dt>Attendance</dt>
                <dd>{{ min($record->attendance_streak, 3) }} of 3 consecutive qualifying meetings</dd>
                @if ($record->attendance_pending && $record->status === 'submitted')<dd>Pending Finalization</dd>@endif
            </div>
            @if ($record->verified_at)<div><dt>Verified</dt><dd>{{ $date($record->verified_at) }}</dd></div>@endif
            @if ($record->decided_at)<div><dt>Decision recorded</dt><dd>{{ $date($record->decided_at) }}</dd></div>@endif
        </dl>
        @if ($record->status === 'declined' && $record->decline_reason)<p>Reason for declining: {{ $record->decline_reason }}</p>@endif
    </section>
    <div class="grid gap-4 md:grid-cols-2">
    <section class="workspace-card admin-record-panel">
        <div class="admin-record-panel-heading"><h2>Identity and residence</h2></div>
        @if ($details === null)<p role="alert">The saved application details could not be read. Contact the administrator.</p>@endif
        <p>Birth date: {{ $record->birth_date }}</p>
        <p>Age at submission: {{ $age ?? 'Not recorded' }}</p>
        <p>Sex: {{ $details['sex'] ?? 'Not recorded' }}</p>
        <p>Valid ID: {{ $details['id_type'] ?? 'Not available' }}</p>
        <p>Residence: {{ $residence ?: 'Not available' }}</p>
    </section>
    <section class="workspace-card admin-record-panel">
        <div class="admin-record-panel-heading"><h2>Contact and livelihood</h2></div>
        <p>Email: {{ $record->contact_email ?: 'Not recorded' }}</p>
        <p>Mobile: {{ $record->contact_number ?: 'Not recorded' }}</p>
        <p>Livelihood: {{ $details['livelihood'] ?? 'Not available' }}</p>
        <p>Fishing activity: {{ ($details['fishing_activity'] ?? '') === 'Other' ? ($details['fishing_activity_other'] ?? 'Other') : ($details['fishing_activity'] ?? 'Not recorded') }}</p>
        <p class="whitespace-pre-wrap">Reason for applying: {{ $details['reason'] ?? 'Not provided' }}</p>
        @if ($record->fishr_number)<p>FishR: {{ $record->fishr_number }}</p>@endif
        <div class="admin-record-actions">
            @if (filled($record->contact_number))<a href="tel:{{ $record->contact_number }}">Call applicant</a>@endif
            @if (filled($record->contact_email))<a href="mailto:{{ $record->contact_email }}">Email applicant</a>@endif
        </div>
    </section>
    </div>
    <section class="workspace-card admin-record-panel">
        <div class="admin-record-panel-heading"><h2>Supporting documents</h2></div>
        <ul class="admin-record-list">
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
                <li class="admin-record-empty">{{ $documents === null ? 'The document list could not be read. Contact the administrator.' : 'No documents are available for this record.' }}</li>
            @endforelse
        </ul>
        @foreach ($details['superseded_documents'] ?? [] as $revision => $previous)
            <details class="mt-4">
                <summary class="cursor-pointer font-semibold">Replaced documents from revision {{ $revision }}</summary>
                <ul>
                    @foreach ($previous as $index => $document)
                        <li class="py-2">
                            <a class="underline" target="_blank" rel="noopener noreferrer"
                               href="{{ route('membership-applications.document', [$record->id, $index, 'revision' => $revision, 'preview' => 1]) }}">
                                Preview previous {{ $document['type'] ?? 'document' }} (opens in a new tab)
                            </a>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endforeach
    </section>
    <section class="workspace-card admin-record-panel">
        <div class="admin-record-panel-heading"><h2>Verification</h2></div>
        @if ($record->membership_overlap)
            <p class="admin-form-alert" role="alert">{{ \App\Services\MembershipEligibility::OVERLAP }}</p>
        @elseif ($record->identity_update_required)
            <p class="admin-form-alert" role="alert">A roster record may match. Distinct identity review requires the membership policy database update. Contact the administrator.</p>
        @elseif ($record->status === 'submitted' || ($record->status === 'verified' && $record->distinct_identity_review_needed))
            <form method="POST" action="{{ route('membership-applications.verify', $record->id) }}" class="admin-project-form mt-4 grid gap-4" data-verification-form>
                @csrf
                <input type="hidden" name="revision" value="{{ $record->revision }}">
                <p>Verify the applicant's identity, residence and supporting documents. If the submitted information does not match the provided identification, return the application for correction.</p>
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
                @endif
                <x-admin.project-field id="review-fishr" name="fishr_number" label="FishR number" :value="$record->fishr_number" maxlength="100" />
                @if ($record->distinct_identity_review_needed)
                    <p id="distinct-identity-help">A roster record may match. Check the supporting records with a System Administrator if the record is outside your assigned scope.</p>
                    <label>
                        <input type="checkbox" name="distinct_identity_reviewed" value="1" required aria-describedby="distinct-identity-help">
                        I checked the records and confirmed this is a different person.
                    </label>
                @endif
                <button type="button" class="workspace-button sm:justify-self-start" data-user-open="verify-application">Verify application</button>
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
            <form class="admin-project-form mt-6 grid gap-4 border-t border-slate-200 pt-6" method="post" action="{{ route('membership-applications.review-decision',$record) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $record->revision }}">
                <x-admin.project-field id="review-reason" name="decline_reason" type="textarea" rows="4" required maxlength="2000"
                    label="Reason for return or decline"
                    help="Returned applicants can read the reason. Decline only for ineligibility. A decline closes this application." />
                <div class="flex flex-wrap gap-3">
                    <button class="workspace-button workspace-button-secondary" name="decision" value="returned">Return for correction</button>
                    <button class="workspace-button action-danger" name="decision" value="declined">Decline application</button>
                </div>
            </form>
        @elseif($record->status==='returned')
            <p>Waiting for corrections. {{ $record->correction_reason }}</p>
        @endif
    </section>
    </div>
@endsection
