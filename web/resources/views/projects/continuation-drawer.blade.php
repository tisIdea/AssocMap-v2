<dialog class="inventory-dialog inventory-drawer continuation-drawer" aria-labelledby="continuation-title" data-continuation-drawer>
    <header class="inventory-dialog-header">
        <div>
            <h2 id="continuation-title" tabindex="-1" data-continuation-title></h2>
            <p>{{ $project->project_name }}</p>
        </div>
        <button class="workspace-button workspace-button-secondary continuation-close" type="button" aria-label="Close" data-continuation-close>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                <path d="m6 6 12 12M18 6 6 18" />
            </svg>
        </button>
    </header>
    <div class="continuation-content" data-continuation-content></div>
</dialog>
<div class="inventory-notice inventory-warning" data-continuation-pending hidden>
    A submission is awaiting confirmation.
    <button type="button" class="workspace-button workspace-button-secondary" data-continuation-retry>Review and retry</button>
</div>
