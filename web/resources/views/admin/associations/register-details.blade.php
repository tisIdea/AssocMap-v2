@php
    $officer = $association->currentFieldAssignment?->officer;
    $president = $association->currentPresidentTerm?->membership;
@endphp

<dl class="admin-record-facts">
    <div><dt>Municipality</dt><dd>{{ $association->barangay->municipality->name }}</dd></div>
    <div><dt>Barangay</dt><dd>{{ $association->barangay->name }}</dd></div>
    <div><dt>Field Officer</dt><dd>{{ $officer ? trim($officer->first_name.' '.$officer->last_name) : 'No current officer' }}</dd></div>
    <div><dt>President</dt><dd>{{ $president ? trim($president->first_name.' '.$president->last_name) : 'No President recorded' }}</dd></div>
    <div><dt>Roster status</dt><dd><x-admin.status :active="! $association->initial_roster_pending">{{ $association->initial_roster_pending ? 'Roster pending' : 'Roster available' }}</x-admin.status></dd></div>
    <div><dt>Current members</dt><dd>{{ number_format($association->member_count) }}</dd></div>
</dl>
