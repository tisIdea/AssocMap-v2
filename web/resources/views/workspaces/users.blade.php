@extends('layouts.admin')
@use('App\Models\AccountRole')

@section('title', 'System Users')

@section('content')
    @php
        $officersOnly = ($filters['role'] ?? null) === AccountRole::FieldOfficer->value;
    @endphp
    <x-admin.page-header title="System Users" :description="$officersOnly ? 'Review current and scheduled Field Officer assignments.' : 'Review account access and association affiliations.'">
        @if ($officersOnly)
            <a class="workspace-button workspace-button-secondary" href="{{ route('admin.workspace.users') }}">All system users</a>
        @else
            <a class="workspace-button workspace-button-secondary" href="{{ route('admin.workspace.users', ['role' => AccountRole::FieldOfficer->value]) }}">Field Officer assignments</a>
        @endif
        <a class="workspace-button" href="{{ route('admin.invitations.index') }}">Staff Invitations</a>
    </x-admin.page-header>
    <x-admin.feedback heading="Please review your request." />
    @unless ($enabled)
        <p class="workspace-notice" role="status">Account status changes are unavailable until the database update is applied.</p>
    @endunless

    <div class="system-users">
        <dl class="user-totals">
            @foreach (['total' => 'Total users', 'active' => 'Active', 'suspended' => 'Suspended', 'invited' => 'Invited'] as $key => $label)
                <div class="workspace-card user-{{ $key }}">
                    <dt>{{ $label }}</dt>
                    <dd>{{ number_format($key === 'total' ? $counts->sum() : ($counts[$key] ?? 0)) }}</dd>
                </div>
            @endforeach
        </dl>
        <form class="workspace-card user-filters" action="{{ route('admin.workspace.users') }}" role="search">
            <input type="search" name="q" aria-label="Search by name or email" placeholder="Search by name or email" maxlength="255" value="{{ $filters['q'] ?? '' }}">
            <select name="role" aria-label="Account role">
                <option value="">All roles</option>
                @foreach ($roles as $code => $label)
                    <option value="{{ $code }}" @selected(($filters['role'] ?? '') === $code)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="status" aria-label="Account status">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ ucfirst($status->value) }}</option>
                @endforeach
            </select>
            <button class="workspace-button">Apply filters</button>
            <a class="workspace-button workspace-button-secondary" href="{{ route('admin.workspace.users') }}">Reset</a>
        </form>

        <x-admin.record-table label="System user accounts" class="user-table system-accounts-table">
            <thead><tr>
                <th scope="col">User</th><th scope="col">Account role</th><th scope="col">Association</th>
                <th scope="col">{{ $officersOnly ? 'Assignments' : 'Association role' }}</th>
                <th scope="col">Status</th><th scope="col">Actions</th>
            </tr></thead>
            <tbody>
                @forelse ($rows as $user)
                    @php
                        $self = $user->is(auth()->user());
                        $status = $user->status->value;
                        $assigned = $user->coverage->isNotEmpty();
                        $fieldOfficer = $user->role === AccountRole::FieldOfficer;
                        $action = ! $enabled || $self || $assigned ? null : ($user->is_active ? 'Deactivate' : ($user->canBeReactivated() ? 'Reactivate' : null));
                        $role = $roles[$user->role->value];
                        $initials = mb_strtoupper(mb_substr($user->first_name, 0, 1).mb_substr($user->last_name, 0, 1)) ?: '?';
                        $association = implode(', ', $user->affiliations) ?: '—';
                        $associationRole = implode(', ', $user->association_roles);
                    @endphp
                    <tr>
                        <th scope="row">
                            <div class="user-identity">
                                <span aria-hidden="true">{{ $initials }}</span>
                                <div>{{ $user->display_name }} @if ($self) (You) @endif<small>{{ $user->email }}</small></div>
                            </div>
                        </th>
                        <td data-label="Account role">{{ $role }}</td>
                        <td data-label="Association">{{ $association }}</td>
                        @if ($officersOnly)
                            <td data-label="Assignments">
                                {{ count($user->affiliations) }} current
                                <span class="admin-record-note block">{{ $user->coverage->count() - count($user->affiliations) }} scheduled</span>
                            </td>
                        @else
                            <td data-label="Association role">{{ $associationRole ?: '—' }}</td>
                        @endif
                        <td class="user-state"><x-admin.status :active="$user->is_active" class="user-{{ $status }}">{{ ucfirst($status) }}</x-admin.status></td>
                        <td>
                            <div class="user-actions">
                                @if ($fieldOfficer)
                                    <button type="button" data-user-open="assignments-{{ $user->id }}" class="workspace-button workspace-button-secondary"
                                        aria-haspopup="dialog" aria-controls="assignments-{{ $user->id }}"
                                        aria-label="View assignments for {{ $user->display_name }}">View assignments</button>
                                @endif
                                <button type="button" data-user-open="details-{{ $user->id }}" class="workspace-button workspace-button-secondary"
                                    aria-haspopup="dialog" aria-controls="details-{{ $user->id }}">{{ $assigned ? 'View & reassign' : 'View details' }}<span class="workspace-sr-only"> for {{ $user->display_name }}</span></button>
                                @if ($action)
                                    <button type="button" data-user-open="confirm-{{ $user->id }}" class="workspace-button user-{{ strtolower($action) }}">{{ $action }}</button>
                                @endif
                            </div>
                            @if ($fieldOfficer)
                                @include('workspaces.user-assignments')
                            @endif
                            <dialog class="admin-area-dialog user-drawer user-details" id="details-{{ $user->id }}" aria-labelledby="name-{{ $user->id }} identity-{{ $user->id }}">
                                <header class="admin-area-dialog-heading">
                                    <h2 id="name-{{ $user->id }}">User details</h2>
                                    <button type="button" class="workspace-button workspace-button-secondary" data-user-close aria-label="Close details">
                                        <x-icon name="close" width="20" height="20" />
                                    </button>
                                </header>
                                <div class="admin-area-dialog-body">
                                    <div class="user-identity">
                                        <span aria-hidden="true">{{ $initials }}</span>
                                        <div>
                                            <div class="user-details-name">
                                                <strong id="identity-{{ $user->id }}">{{ $user->display_name }}@if ($self) (You)@endif</strong>
                                                <x-admin.status :active="$user->is_active" class="user-{{ $status }}">{{ ucfirst($status) }}</x-admin.status>
                                            </div>
                                            <small><span class="workspace-sr-only">Email address </span>{{ $user->email }}</small>
                                        </div>
                                    </div>
                                    <dl class="user-details-facts">
                                        <div><dt>Account role</dt><dd>{{ $role }}</dd></div>
                                        <div><dt>Association</dt><dd>{{ $association }}</dd></div>
                                        @if ($associationRole)
                                            <div><dt>Association role</dt><dd>{{ $associationRole }}</dd></div>
                                        @endif
                                        <div><dt>Account created</dt><dd>{{ $user->created_at?->timezone('Asia/Manila')->format('M j, Y') ?? 'Unavailable' }}</dd></div>
                                    </dl>
                                    @if ($assigned)
                                        <h3>Reassign coverage</h3>
                                        <p>Transfer all current and future assignments before deactivation. Current coverage and pending work move immediately. Scheduled coverage keeps its start date.</p>
                                        @if (! $user->coverage->first()->supportsTransferHistory())
                                            <p>Reassignment requires the database update.</p>
                                        @elseif ($officers->count() > 1)
                                            <form method="POST" action="{{ route('admin.users.reassign', $user->id) }}">
                                                @csrf
                                                @method('PATCH')
                                                @foreach ($user->coverage as $period)
                                                    <input type="hidden" name="assignment_versions[{{ $period->id }}]" value="{{ $period->transferVersion() }}">
                                                @endforeach
                                                <label>Assignment (Manila dates)
                                                    <select name="assignment_id" required>
                                                        <option value="">Choose an assignment</option>
                                                        @foreach ($user->coverage as $period)
                                                            <option value="{{ $period->id }}">{{ $period->association->name }} · {{ max($today, $period->starts_on->toDateString()) }}{{ $period->ends_on ? ' until '.$period->ends_on->toDateString().' (exclusive)' : ' onward' }}</option>
                                                        @endforeach
                                                    </select>
                                                </label>
                                                <label>Replacement Field Officer
                                                    <select name="field_officer_id" required>
                                                        <option value="">Choose an officer</option>
                                                        @foreach ($officers as $officer)
                                                            @continue($officer->is($user))
                                                            <option value="{{ $officer->id }}">{{ $officer->first_name }} {{ $officer->last_name }} ({{ $officer->email }})</option>
                                                        @endforeach
                                                    </select>
                                                </label>
                                                <label>Reason (required)
                                                    <textarea name="reason" required maxlength="500" rows="3"></textarea>
                                                </label>
                                                <button class="workspace-button" name="confirmed" value="1">Confirm reassignment</button>
                                            </form>
                                        @else
                                            <p>No other active Field Officer is available. Coverage must remain in place.</p>
                                        @endif
                                    @elseif ($status === 'invited')
                                        <p>Complete the existing invitation or activation process to enable access.</p>
                                    @elseif ($status === 'suspended' && ! $action)
                                        <p>This account cannot be reactivated here.</p>
                                    @endif
                                    @if (! $self && $enabled && $status !== 'invited' && ! $user->activation_rejected_at)
                                        <details class="user-recovery">
                                            <summary>
                                                <x-icon name="shield-check" width="20" height="20" />
                                                Assist recovery
                                                <x-icon name="chevron-down" width="18" height="18" />
                                            </summary>
                                            <form method="post" action="{{ route('admin.recovery') }}">
                                                @csrf
                                                <input type="hidden" name="user_id" value="{{ $user->id }}">
                                                <input type="hidden" name="access_version" value="{{ $user->access_version }}">
                                                <label>Replacement email<input type="email" name="replacement" required></label>
                                                <label>Reason<textarea name="reason" required maxlength="500" rows="2"></textarea></label>
                                                <label class="user-identity-check">
                                                    <input type="checkbox" name="identity_checked" required>
                                                    I verified identity and account ownership independently.
                                                </label>
                                                <button class="workspace-button">Send verification</button>
                                            </form>
                                        </details>
                                    @endif
                                </div>
                                <footer class="user-actions">
                                    <button type="button" class="workspace-button workspace-button-secondary" data-user-close>Close</button>
                                    @if ($action)
                                        <button type="button" data-user-open="confirm-{{ $user->id }}" class="workspace-button user-{{ strtolower($action) }}">{{ $action }} account</button>
                                    @endif
                                </footer>
                            </dialog>
                            @if ($action)
                                <dialog class="admin-area-dialog" id="confirm-{{ $user->id }}" aria-labelledby="question-{{ $user->id }}">
                                    <form method="POST" action="{{ route('admin.users.status', $user->id) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="action" value="{{ strtolower($action) }}">
                                        <input type="hidden" name="access_version" value="{{ $user->access_version }}">
                                        <div class="admin-area-dialog-body">
                                            <h2 id="question-{{ $user->id }}">{{ $action }} account?</h2>
                                            <p><strong>{{ $user->display_name }}</strong><br>{{ $user->email }} · {{ $role }}</p>
                                            <p>{{ $user->is_active ? 'Access will stop immediately. Memberships, assignments and history will stay intact.' : 'The user must sign in again. Current permissions and membership rules still apply.' }}</p>
                                            <label>Reason (required)
                                                <textarea name="reason" required maxlength="500" rows="3" placeholder="Explain this change for the audit log"></textarea>
                                            </label>
                                        </div>
                                        <footer class="user-actions">
                                            <button type="button" class="workspace-button workspace-button-secondary" data-user-close>Cancel</button>
                                            <button class="workspace-button user-{{ strtolower($action) }}" name="confirmed" value="1">{{ $action }} account</button>
                                        </footer>
                                    </form>
                                </dialog>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">No accounts found. Try a different search or reset the filters.</td></tr>
                @endforelse
            </tbody>
        </x-admin.record-table>
        <p>{{ number_format($rows->total()) }} matching {{ Str::plural('account', $rows->total()) }}</p>
        <x-admin.record-pagination :records="$rows" label="System users" />
    </div>
@endsection
