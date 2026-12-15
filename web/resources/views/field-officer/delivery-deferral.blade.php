<details class="workspace-card admin-record-panel">
    <summary>{{ $selected->deferred_reason ? 'Resume this delivery' : 'Defer this delivery' }}</summary>
    <form method="POST" action="{{ route('field-officer.projects.deliveries.deferral', [$project, $selected->id]) }}" class="admin-project-form">
        @csrf
        @method('PATCH')
        @if ($selected->deferred_reason)
            <x-admin.project-field name="scheduled_on" id="resumed_date" label="New delivery date" type="date" required />
            @if ($selected->stock_type !== null && $receipts->isEmpty() && $submissions->isEmpty())
                @include('field-officer.receiving-site-field', ['siteFieldId' => 'resumed_site_id'])
            @endif
            <button class="workspace-button" name="action" value="resume">Resume delivery</button>
        @else
            <x-admin.project-field name="deferred_reason" label="Reason for deferral" type="textarea" rows="2" maxlength="2000" required />
            <button class="workspace-button" name="action" value="defer">Defer delivery</button>
        @endif
    </form>
</details>
