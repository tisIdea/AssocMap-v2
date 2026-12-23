<dialog class="inventory-dialog inventory-drawer" aria-labelledby="finance-drawer-title" data-finance-drawer @if ($detailOpen ?? false) data-finance-detail @endif>
    <header class="inventory-dialog-header">
        <div>
            <h2 id="finance-drawer-title" tabindex="-1" data-finance-title>Financial record</h2>
            <p data-finance-context>{{ $project->project_name }}</p>
        </div>
        <button class="workspace-button workspace-button-secondary" type="button" data-finance-close aria-label="Close financial record">Close</button>
    </header>
    <div data-finance-content></div>
</dialog>
