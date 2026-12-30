<dialog class="admin-area-dialog user-drawer" id="assignments-{{ $user->id }}" aria-labelledby="assignments-heading-{{ $user->id }}">
    <header class="admin-area-dialog-heading">
        <h2 id="assignments-heading-{{ $user->id }}">Field Officer assignments</h2>
        <button type="button" class="workspace-button workspace-button-secondary" data-user-close aria-label="Close assignments">×</button>
    </header>
    <div class="admin-area-dialog-body">
        <strong>{{ $user->display_name }}</strong>
        <p class="admin-record-note">{{ $user->email }}</p>
        <ul class="admin-record-list user-assignment-list" role="list" aria-label="Assignments in Manila time">
            @forelse ($user->coverage as $period)
                @php($current = $period->starts_on->toDateString() <= $today)
                <li class="admin-record-row">
                    <div class="user-assignment-heading">
                        <a class="admin-record-name" href="{{ route('admin.associations.show', $period->association) }}">{{ $period->association->name }}</a>
                        <x-admin.status :active="$current">{{ $current ? 'Current' : 'Scheduled' }}</x-admin.status>
                    </div>
                    <dl class="admin-record-facts">
                        <div><dt>Starts</dt><dd>{{ $period->starts_on->format('M j, Y') }}</dd></div>
                        <div><dt>Ends before</dt><dd>{{ $period->ends_on?->format('M j, Y') ?? 'Open-ended' }}</dd></div>
                    </dl>
                </li>
            @empty
                <li>No current or scheduled assignments.</li>
            @endforelse
        </ul>
    </div>
    <footer class="user-actions">
        <button type="button" class="workspace-button workspace-button-secondary" data-user-close>Close</button>
    </footer>
</dialog>
