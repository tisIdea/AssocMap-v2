@props(['association', 'members', 'memberSearch', 'today', 'roles', 'accountStatuses', 'overviewUrl', 'rosterUrl', 'editRoute'])

<section class="staff-roster staff-roster-panel admin-association-members" id="association-members" aria-labelledby="association-members-heading">
    <div class="staff-roster-panel-heading admin-association-members-heading">
        <div>
            <h2 id="association-members-heading">Member Roster</h2>
            <p>{{ number_format($association->member_count) }} current {{ Str::plural('member', $association->member_count) }}</p>
        </div>
        <form method="GET" action="{{ $overviewUrl }}#association-members" role="search" aria-label="Search current association members">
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
        <x-admin.member-roster-table :memberships="$members" :association="$association" :edit-route="$editRoute"
            :roles="$roles" :account-statuses="$accountStatuses" :today="$today" />
    @else
        <p class="admin-record-empty">{{ $memberSearch !== '' ? 'No current members match this search.' : 'No current members are recorded.' }}</p>
    @endif
    <footer class="staff-roster-footer">
        <span>{{ number_format($members->count()) }} of {{ number_format($members->total()) }} {{ Str::plural('member', $members->total()) }} shown</span>
        @if ($memberSearch !== '')
            <a href="{{ $overviewUrl }}#association-members">Clear search</a>
        @endif
        <x-admin.record-pagination :records="$members->fragment('association-members')" label="Association member pages" />
        <a href="{{ $rosterUrl }}">View full roster →</a>
    </footer>
</section>
