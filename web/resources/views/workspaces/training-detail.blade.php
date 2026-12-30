@isset($listUrl)
    <dialog id="training-details" class="inventory-dialog inventory-drawer training-drawer training-detail"
        aria-labelledby="training-detail-title" data-training-detail="{{ $detail->id }}">
        <header class="training-heading"><strong>Training Details</strong><button type="button" @isset($listUrl) class="workspace-button workspace-button-secondary" @endisset data-training-close>Close</button></header>
@else
    <aside class="workspace-card training-detail" id="training-details" aria-labelledby="training-detail-title">
@endisset
    <header class="training-heading">
        <div>
            <span class="training-badge" data-state="{{ $detail->label }}">{{ $detail->label }}</span>
            @if ($detail->cancellation_locked)<span class="training-badge" data-state="Locked">Cancellation Locked</span>@endif
            <h2 id="training-detail-title">{{ $detail->title }}</h2>
        </div>
        @unless (isset($listUrl))
            <a class="workspace-button workspace-button-secondary" href="{{ route($calendarRoute, $calendarParams) }}">Close details</a>
        @endunless
    </header>
    @include('workspaces.training-facts')
    @if ($detail->description)<h3>Objectives</h3><p class="training-text">{{ $detail->description }}</p>@endif
    @if ($detail->label === 'Past')<p class="training-notice">The scheduled date has passed. Completion has not been recorded.</p>@endif
    @if ($workspace !== 'member' && filled($detail->cancellation_reason ?? null))
        <div class="training-error">
            <strong>Staff cancellation reason</strong>
            <p class="training-text">{{ $detail->cancellation_reason }}</p>
            <small>{{ trim($detail->first_name.' '.$detail->last_name) }} &middot;
                {{ \Carbon\CarbonImmutable::parse($detail->cancelled_at)->tz('Asia/Manila')->format('M j, Y, g:i A') }} PHT</small>
        </div>
    @endif
    @if ($write && $detail->can_cancel)
        <p class="training-notice">Cancel by {{ \Carbon\CarbonImmutable::parse($detail->scheduled_on)->subDay()->format('M j') }}, 11:59 PM PHT.</p>
    @elseif ($write && $detail->can_edit && $detail->cancellation_locked)
        <p class="training-notice">Cancellation is locked. Details can still be edited before {{ $detail->display_time }} PHT.</p>
    @endif
    @if ($write && ($detail->can_edit || $detail->can_cancel))
        <div class="training-form-actions">
            @if ($detail->can_edit)<button class="workspace-button" type="button" data-training-open="training-edit" disabled>{{ isset($listUrl) ? 'Edit Details' : 'Edit session details' }}</button>@endif
            @if ($detail->can_cancel)<button class="training-danger" type="button" data-training-open="training-cancel" disabled>{{ isset($listUrl) ? 'Cancel Training' : 'Cancel training' }}</button>@endif
        </div>
    @endif
@isset($listUrl)
    </dialog>
@else
    </aside>
@endisset
@if ($write && $detail->can_edit)
    <dialog id="training-edit" class="inventory-dialog inventory-drawer training-drawer" aria-labelledby="training-edit-title" data-training-offline-dialog>
        <header class="training-heading"><h2 id="training-edit-title">Edit Training Details</h2><button type="button" @isset($listUrl) class="workspace-button workspace-button-secondary" @endisset data-training-close>Close</button></header>
        <p class="training-notice">The association, project, date and time are locked.</p>
        @include('workspaces.training-facts')
        <form method="POST" action="{{ route('projects.training-sessions.update', [$detail->project_id, $detail->id]) }}"
            data-training-form data-refresh="{{ request()->fullUrl() }}">
            @csrf
            <fieldset data-training-fields>@include('workspaces.training-fields', ['record' => $detail])</fieldset>
            @include('workspaces.training-feedback')
            <footer class="training-form-actions">
                <button type="button" @isset($listUrl) class="workspace-button workspace-button-secondary" @endisset data-training-close>Discard changes</button>
                <button class="workspace-button" type="submit" data-training-submit>Save changes</button>
            </footer>
        </form>
    </dialog>
@endif
@if ($write && $detail->can_cancel)
    <dialog id="training-cancel" class="inventory-dialog training-drawer" aria-labelledby="training-cancel-title" data-training-offline-dialog>
        <header class="training-heading"><h2 id="training-cancel-title">Cancel training</h2><button type="button" @isset($listUrl) class="workspace-button workspace-button-secondary" @endisset data-training-close>Close</button></header>
        <form method="POST" action="{{ route('projects.training-sessions.cancel', [$detail->project_id, $detail->id]) }}"
            data-training-form data-refresh="{{ request()->fullUrl() }}">
            @csrf
            <fieldset data-training-fields>
                <p>This cannot be undone. The session will remain in project history as Cancelled.</p>
                <p class="training-facts"><strong>{{ $detail->title }}</strong>
                    <span>{{ \Carbon\CarbonImmutable::parse($detail->activity_date)->format('M j, Y') }} &middot; {{ $detail->display_time }} PHT</span>
                </p>
                <label>Cancellation reason <textarea name="cancellation_reason" rows="4" maxlength="4000" required></textarea></label>
            </fieldset>
            @include('workspaces.training-feedback')
            <footer class="training-form-actions">
                <button type="button" @isset($listUrl) class="workspace-button workspace-button-secondary" @endisset data-training-close>Keep training</button>
                <button type="submit" class="training-danger" data-training-submit>{{ isset($listUrl) ? 'Cancel Training' : 'Confirm cancellation' }}</button>
            </footer>
        </form>
    </dialog>
@endif
