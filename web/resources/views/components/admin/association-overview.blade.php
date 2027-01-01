@props(['association', 'activeProjectCount', 'commodities', 'registrationUrl', 'projectCreateUrl', 'presidentUrl' => null, 'showMemberCount' => false])
@php
    $barangay = $association->barangay;
    $municipality = $barangay->municipality;
    $reference = $association->registrationReference;
    $officer = $showMemberCount ? null : $association->currentFieldAssignment?->officer;
    $officerName = $officer ? trim($officer->first_name.' '.$officer->last_name) : 'No current Field Officer';
    $presidentName = $association->currentPresidentTerm?->membership?->full_name ?? 'No President recorded';
@endphp

<div class="admin-association-summary" aria-label="Association summary">
    <section class="admin-association-summary-card" aria-labelledby="overview-registration">
        <div class="admin-association-summary-heading">
            <h2 id="overview-registration">Registration</h2>
            <a href="{{ $registrationUrl }}">Update<span class="workspace-sr-only"> registration reference</span></a>
        </div>
        <strong>{{ $reference?->issuing_agency ?? 'Not recorded' }}</strong>
        @if ($reference)<code>{{ $reference->registration_number }}</code>@endif
    </section>
    <section class="admin-association-summary-card" aria-labelledby="overview-assignment">
        <h2 id="overview-assignment">{{ $showMemberCount ? 'Number of members' : 'Assigned Field Officer' }}</h2>
        <strong>{{ $showMemberCount ? number_format($association->member_count) : $officerName }}</strong>
    </section>
    <section class="admin-association-summary-card" aria-labelledby="overview-president">
        <h2 id="overview-president">Association President</h2>
        <strong>{{ $presidentName }}</strong>
        @if ($presidentUrl)<a href="{{ $presidentUrl }}">Manage association officers</a>@endif
    </section>
    <section class="admin-association-summary-card" aria-labelledby="overview-projects">
        <h2 id="overview-projects">Active Projects</h2>
        <strong class="admin-association-project-count">{{ number_format($activeProjectCount) }}</strong>
        <a href="{{ $projectCreateUrl }}">Register project</a>
    </section>
</div>

<section class="workspace-card admin-record-panel admin-association-info" aria-labelledby="association-details-heading">
    <div class="admin-record-panel-heading">
        <h2 id="association-details-heading">Association Information</h2>
        @if ($association->established_on)<p>Established {{ $association->established_on->format('M j, Y') }}</p>@endif
    </div>
    <dl class="admin-association-info-grid">
        <div class="admin-association-mobile-fact">
            <dt>Registration</dt>
            <dd>
                @if ($reference){{ $reference->issuing_agency }} · <code>{{ $reference->registration_number }}</code>@else Not recorded @endif
                <a href="{{ $registrationUrl }}">Update</a>
            </dd>
        </div>
        @unless ($showMemberCount)
            <div class="admin-association-mobile-fact"><dt>Field Officer</dt><dd>{{ $officerName }}</dd></div>
        @endunless
        <div class="admin-association-mobile-fact"><dt>President</dt><dd>{{ $presidentName }} @if ($presidentUrl) · <a href="{{ $presidentUrl }}">Manage association officers</a>@endif</dd></div>
        <div><dt>Municipality</dt><dd>{{ $municipality->name }}</dd></div>
        <div><dt>Barangay</dt><dd>{{ $barangay->name }}</dd></div>
        <div><dt>{{ $showMemberCount ? 'Number of members' : 'Current Members' }}</dt><dd>{{ number_format($association->member_count) }}{{ $association->initial_roster_pending ? ' · Roster pending' : '' }}</dd></div>
        <div><dt>Active Project Commodities</dt><dd>{{ $commodities->isNotEmpty() ? $commodities->implode(', ') : 'None recorded' }}</dd></div>
        <div class="admin-association-mobile-fact"><dt>Project setup</dt><dd><a href="{{ $projectCreateUrl }}">Register project</a></dd></div>
    </dl>
    {{ $slot }}
    <x-association-cover :association="$association" editable />
</section>
