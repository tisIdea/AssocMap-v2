@extends('layouts.admin')

@section('title', $association->name)
@section('workspace-context-label', 'Association Management')
@section('admin-mobile-context', 'Association Management')
@section('main-class', 'admin-association-page admin-association-overview')

@section('content')
    @php
        $barangay = $association->barangay;
        $municipality = $barangay->municipality;
        $reference = $association->registrationReference;
        $officer = $association->currentFieldAssignment?->officer;
        $president = $association->currentPresidentTerm?->membership;
        $officerName = $officer ? trim($officer->first_name.' '.$officer->last_name) : 'No current Field Officer';
        $presidentName = $president ? trim($president->first_name.' '.$president->last_name) : 'No President recorded';
        $projectsUrl = route('admin.projects.index', ['association_id' => $association->id, 'attention' => 'active']);
        $rosterUrl = route('admin.associations.members.index', $association);
        $registrationUrl = route('admin.associations.show', [$association, 'edit_registration' => 1]).'#registration-reference';
    @endphp

    <p class="admin-record-back"><a href="{{ route('admin.associations.index') }}">← Back to Associations</a></p>
    <header class="dashboard-heading admin-association-heading">
        <div>
            <div class="admin-area-title">
                <h1>{{ $association->name }}</h1>
                <x-admin.status :active="$activeProjectCount > 0">{{ $activeProjectCount > 0 ? 'Active projects' : 'No active projects' }}</x-admin.status>
            </div>
            <p>{{ $association->acronym ? $association->acronym.' · ' : '' }}{{ $municipality->name }}, Barangay {{ $barangay->name }}</p>
        </div>
        <a class="workspace-button" href="{{ $projectsUrl }}"><x-icon name="folder-kanban" width="18" height="18" /> View Active Projects ({{ number_format($activeProjectCount) }})</a>
    </header>
    <x-admin.feedback :validation="false" />

    <div class="admin-record-sections">
        <div class="admin-association-summary" aria-label="Association summary">
            <section class="admin-association-summary-card" aria-labelledby="overview-registration">
                <div class="admin-association-summary-heading">
                    <h2 id="overview-registration">Registration</h2>
                    <a href="{{ $registrationUrl }}">Update<span class="workspace-sr-only"> registration reference</span></a>
                </div>
                <strong>{{ $reference?->issuing_agency ?? 'Not recorded' }}</strong>
                @if ($reference)<code>{{ $reference->registration_number }}</code>@endif
            </section>
            <section class="admin-association-summary-card" aria-labelledby="overview-officer">
                <h2 id="overview-officer">Assigned Field Officer</h2>
                <strong>{{ $officerName }}</strong>
            </section>
            <section class="admin-association-summary-card" aria-labelledby="overview-president">
                <h2 id="overview-president">Association President</h2>
                <strong>{{ $presidentName }}</strong>
                <a href="{{ route('admin.associations.president.edit', $association) }}">Appoint an officer</a>
            </section>
            <section class="admin-association-summary-card" aria-labelledby="overview-projects">
                <h2 id="overview-projects">Active Projects</h2>
                <strong class="admin-association-project-count">{{ number_format($activeProjectCount) }}</strong>
                <a href="{{ route('admin.projects.create', ['association' => $association->id]) }}">Register project</a>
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
                <div class="admin-association-mobile-fact"><dt>Field Officer</dt><dd>{{ $officerName }}</dd></div>
                <div class="admin-association-mobile-fact"><dt>President</dt><dd>{{ $presidentName }} · <a href="{{ route('admin.associations.president.edit', $association) }}">Appoint an officer</a></dd></div>
                <div><dt>Municipality</dt><dd>{{ $municipality->name }}</dd></div>
                <div><dt>Barangay</dt><dd>{{ $barangay->name }}</dd></div>
                <div><dt>Current Members</dt><dd>{{ number_format($association->member_count) }}{{ $association->initial_roster_pending ? ' · Roster pending' : '' }}</dd></div>
                <div><dt>Active Project Commodities</dt><dd>{{ $commodities->isNotEmpty() ? $commodities->implode(', ') : 'None recorded' }}</dd></div>
                <div class="admin-association-mobile-fact"><dt>Project setup</dt><dd><a href="{{ route('admin.projects.create', ['association' => $association->id]) }}">Register project</a></dd></div>
            </dl>
            <form method="POST" action="{{ route('admin.associations.description.update', $association) }}" class="mt-6">
                @csrf
                @method('PATCH')
                <label for="association-description" class="block text-sm font-semibold">Public association description</label>
                <p class="mt-1 text-sm">This description will be visible to prospective applicants.</p>
                <textarea id="association-description" name="description" maxlength="2000" rows="4" class="mt-2 block w-full rounded-lg border border-slate-300 p-3" @error('description') aria-invalid="true" aria-describedby="association-description-error" @enderror>{{ old('description', $association->description) }}</textarea>
                @error('description')<p id="association-description-error" role="alert">{{ $message }}</p>@enderror
                <button type="submit" class="workspace-button mt-3">Save description</button>
            </form>
        </section>

        <section class="admin-association-members staff-roster-panel" id="association-members" aria-labelledby="association-members-heading">
            <div class="staff-roster-panel-heading admin-association-members-heading">
                <div>
                    <h2 id="association-members-heading">Association Members</h2>
                    <p>{{ number_format($association->member_count) }} current {{ Str::plural('member', $association->member_count) }}</p>
                </div>
                <form method="GET" action="{{ route('admin.associations.show', $association) }}#association-members" role="search" aria-label="Search current association members">
                    <div class="admin-field admin-area-search">
                        <label for="association-member-search" class="workspace-sr-only">Search member or role</label>
                        <x-icon name="search" width="16" height="16" />
                        <input type="search" maxlength="100" name="member_search" id="association-member-search" value="{{ $memberSearch }}" placeholder="Search member or role…">
                    </div>
                    <button class="workspace-button workspace-button-secondary" type="submit">Search</button>
                </form>
                <a class="workspace-button workspace-button-secondary admin-association-roster-link" href="{{ $rosterUrl }}"><x-workspace-icon name="members" /> Manage Member Roster</a>
            </div>

            @if ($members->isNotEmpty())
                <x-admin.record-table label="Current association members" class="admin-compact-table staff-roster-table admin-association-member-table">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th scope="col">Member Name</th>
                            <th scope="col">Role</th>
                            <th scope="col">Age</th>
                            <th scope="col">Sex</th>
                            <th scope="col">Account</th>
                            <th scope="col">Status</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        @foreach ($members as $member)
                            @php
                                $name = implode(' ', array_filter([$member->first_name, $member->middle_name, $member->last_name]));
                                $age = $member->birth_date?->diffInYears($today, false);
                                $role = $member->officerTerms->pluck('position')->map(fn (string $position) => Str::headline($position))->implode(', ') ?: 'Member';
                                $sex = $sexOptions[$member->sex] ?? 'Not recorded';
                                $url = route('admin.associations.members.edit', [$association, $member]);
                            @endphp
                            <tr role="row">
                                <th scope="row" role="rowheader">
                                    <a href="{{ $url }}">{{ $name }}</a>
                                    <small class="admin-association-member-meta">FishR: {{ $member->fishr_number ?: 'Not recorded' }}</small>
                                </th>
                                <td role="cell" class="admin-association-member-data">{{ $role }}</td>
                                <td role="cell" class="admin-association-member-data">{{ $age !== null && $age >= 0 ? (int) $age : '—' }}</td>
                                <td role="cell" class="admin-association-member-data">{{ $sex }}</td>
                                <td role="cell" class="admin-association-member-account"><x-admin.status :active="$member->user_id !== null">{{ $member->user_id !== null ? 'Linked' : 'Unlinked' }}</x-admin.status></td>
                                <td role="cell" class="admin-association-member-data">Current</td>
                                <td role="cell" class="staff-roster-actions"><a href="{{ $url }}" aria-label="View {{ $name }}">View <span aria-hidden="true">→</span></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-admin.record-table>
            @else
                <p class="admin-record-empty">{{ $memberSearch !== '' ? 'No current members match this search.' : 'No current members are recorded.' }}</p>
            @endif
            <footer class="staff-roster-footer">
                <span>{{ number_format($members->count()) }} of {{ number_format($members->total()) }} {{ Str::plural('member', $members->total()) }} shown</span>
                @if ($memberSearch !== '')
                    <a href="{{ route('admin.associations.show', $association) }}#association-members">Clear search</a>
                @endif
                <x-admin.record-pagination :records="$members->fragment('association-members')" label="Association member pages" />
                <a href="{{ $rosterUrl }}">View full roster →</a>
            </footer>
        </section>

        @include('admin.associations.registration-reference-panel', [
            'referenceRoutes' => 'admin.associations',
            'openRegistration' => request()->boolean('edit_registration'),
        ])

        <section class="workspace-card admin-record-panel" aria-labelledby="assignments-heading">
            <div class="admin-record-panel-heading"><h2 id="assignments-heading">Field Officer assignments</h2></div>
            <ul class="admin-record-list" role="list">
                @forelse ($assignments as $assignment)
                    <li class="admin-record-row">
                        <strong>{{ $assignment->officer->first_name }} {{ $assignment->officer->last_name }}</strong>
                        <dl class="admin-record-facts">
                            <div><dt>Starts</dt><dd>{{ $assignment->starts_on->format('M j, Y') }}</dd></div>
                            <div><dt>Ends before</dt><dd>{{ $assignment->ends_on?->format('M j, Y') ?? 'Open-ended' }}</dd></div>
                            @if ($assignment->id === $association->currentFieldAssignment?->id)
                                <div><dt>Status</dt><dd><x-admin.status active>Current</x-admin.status></dd></div>
                            @endif
                        </dl>
                    </li>
                @empty
                    <li class="admin-record-empty">No Field Officer assignments recorded.</li>
                @endforelse
            </ul>
            <x-admin.record-pagination :records="$assignments" label="Assignment pages" />
        </section>

        <section class="workspace-card admin-record-panel" aria-labelledby="applications-heading">
            <div class="admin-record-panel-heading">
                <h2 id="applications-heading">New membership applications</h2>
                <x-admin.status :active="(bool) $association->membership_applications_open">{{ $association->membership_applications_open ? 'Accepting applications' : 'Closed to applications' }}</x-admin.status>
            </div>
            <dl class="admin-record-facts">
                @foreach (['submitted' => 'Awaiting verification', 'verified' => 'Awaiting decision', 'approved' => 'Approved', 'declined' => 'Declined'] as $status => $label)
                    <div><dt>{{ $label }}</dt><dd>{{ number_format($applications->get($status, 0)) }}</dd></div>
                @endforeach
            </dl>
            <p class="admin-record-note admin-record-panel-actions">The assigned Field Officer verifies applications. The Association President makes the decision.</p>
        </section>
    </div>
@endsection
