<dialog class="inventory-dialog inventory-drawer" aria-labelledby="harvest-details-title" data-harvest-detail>
    <header class="inventory-dialog-header"><h2 id="harvest-details-title" tabindex="-1">Harvest Details</h2></header>
    <div class="inventory-dialog-body">
        <p role="status" data-harvest-detail-status></p>
        <button type="button" class="workspace-button workspace-button-secondary justify-self-start" data-harvest-detail-retry hidden>Reload details</button>
        <dl class="admin-record-facts" data-harvest-detail-facts></dl>
        @if (isset($tabs['finance']))
            <section class="inventory-notice inventory-info" data-harvest-finance hidden>
                <p><strong data-harvest-available></strong> available for sale or use</p>
                <a class="workspace-button workspace-button-secondary mt-2" data-harvest-finance-link>Open Financial Records</a>
            </section>
        @endif
        @if ($harvest['admin'])
            <section class="inventory-panel" data-harvest-audit hidden>
                <header><h3>Administrative and Audit Details</h3></header>
                <dl class="admin-record-facts production-facts" data-harvest-audit-facts></dl>
            </section>
            <p class="inventory-notice inventory-warning" data-harvest-correction-block hidden></p>
        @endif
    </div>
    <footer class="inventory-dialog-footer">
        <form method="dialog"><button class="workspace-button workspace-button-secondary">Close</button></form>
        @if ($financeWrites)
            <button type="button" class="workspace-button" data-allocation="sale" hidden>Record sale</button>
            <button type="button" class="workspace-button workspace-button-secondary" data-allocation="use" hidden>Record use</button>
        @endif
        @if (isset($harvestCommands['harvest-correct']))
            <button type="button" class="workspace-button" data-production-open="harvest-correct" hidden disabled>Correct Harvest</button>
        @endif
    </footer>
</dialog>

@if ($financeWrites)
    <div data-harvest-finance-workspace>
        @include('projects.finance-drawer')
        @php($finance = \App\Services\Project\FinanceWorkspace::recorder(auth('web')->user(), $project))
        @foreach (['sale', 'use'] as $mode)
            @include('projects.finance-form', ['record' => null])
        @endforeach
        <p class="inventory-notice inventory-warning" data-finance-pending hidden>
            A submission is awaiting confirmation.
            <button class="workspace-button workspace-button-secondary" type="button" data-finance-resume>Review and retry</button>
        </p>
    </div>
@endif
