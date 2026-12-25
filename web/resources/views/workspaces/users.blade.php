@extends('layouts.admin')

@section('title', 'System Users')

@section('content')
    <x-admin.page-header title="System Users" description="Review account access and association affiliations.">
        <a class="workspace-button" href="{{ route('admin.invitations.index') }}">Field Officer Invitations</a>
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

        <x-admin.record-table label="System user accounts" class="user-table">
            <thead><tr>
                <th scope="col">User</th><th scope="col">Role</th><th scope="col">Association</th>
                <th scope="col">Status</th><th scope="col">Actions</th>
            </tr></thead>
            <tbody>
                @forelse ($rows as $user)
                    @php
                        $self = $user->is(auth()->user());
                        $status = $user->status->value;
                        $action = ! $enabled || $self ? null : ($user->is_active ? 'Deactivate' : ($user->canBeReactivated() ? 'Reactivate' : null));
                        $role = $roles[$user->role->value];
                        $association = implode(', ', $user->affiliations) ?: '—';
                    @endphp
                    <tr>
                        <th scope="row">
                            <div class="user-identity">
                                <span aria-hidden="true">{{ mb_strtoupper(mb_substr($user->first_name, 0, 1).mb_substr($user->last_name, 0, 1)) ?: '?' }}</span>
                                <div>{{ $user->display_name }} @if ($self) (You) @endif<small>{{ $user->email }}</small></div>
                            </div>
                        </th>
                        <td data-label="Role">{{ $role }}</td>
                        <td data-label="Association">{{ $association }}</td>
                        <td class="user-state"><x-admin.status :active="$user->is_active" class="user-{{ $status }}">{{ ucfirst($status) }}</x-admin.status></td>
                        <td>
                            <div class="user-actions">
                                <button type="button" data-user-open="details-{{ $user->id }}" class="workspace-button workspace-button-secondary">View details</button>
                                @if ($action)
                                    <button type="button" data-user-open="confirm-{{ $user->id }}" class="workspace-button user-{{ strtolower($action) }}">{{ $action }}</button>
                                @endif
                            </div>
                            <dialog class="admin-area-dialog user-drawer" id="details-{{ $user->id }}" aria-labelledby="name-{{ $user->id }}">
                                <header class="admin-area-dialog-heading">
                                    <h2 id="name-{{ $user->id }}">User details</h2>
                                    <button type="button" class="workspace-button workspace-button-secondary" data-user-close aria-label="Close details">×</button>
                                </header>
                                <div class="admin-area-dialog-body">
                                    <strong>{{ $user->display_name }}</strong>
                                    <x-admin.status :active="$user->is_active" class="user-{{ $status }}">{{ ucfirst($status) }}</x-admin.status>
                                    <dl>
                                        <dt>Email address</dt><dd>{{ $user->email }}</dd>
                                        <dt>Account role</dt><dd>{{ $role }}</dd>
                                        <dt>Association</dt><dd>{{ $association }}</dd>
                                        <dt>Account created</dt><dd>{{ $user->created_at?->timezone('Asia/Manila')->format('M j, Y') ?? 'Unavailable' }}</dd>
                                    </dl>
                                    @if ($status === 'invited')
                                        <p>Complete the existing invitation or activation process to enable access.</p>
                                    @elseif ($status === 'suspended' && ! $action)
                                        <p>This account cannot be reactivated here.</p>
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
                    <tr><td colspan="5">No accounts found. Try a different search or reset the filters.</td></tr>
                @endforelse
            </tbody>
        </x-admin.record-table>
        <p>{{ number_format($rows->total()) }} matching {{ Str::plural('account', $rows->total()) }}</p>
        <x-admin.record-pagination :records="$rows" label="System users" />
    </div>
@endsection
