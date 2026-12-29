@php
    $routes = [
        'sites' => route('projects.sites.index', $project, false),
        'installations' => route('projects.sites.installations', [$project, 'SITE_ID'], false),
        'units' => route('projects.sites.units', [$project, 'SITE_ID'], false),
        'inspections' => route('projects.sites.units.inspections', [$project, 'SITE_ID', 'UNIT_ID'], false),
        'start' => route('projects.sites.installations.start', [$project, 'SITE_ID'], false),
        'complete' => route('projects.sites.installations.complete', [$project, 'SITE_ID'], false),
        'register' => route('projects.sites.units.store', [$project, 'SITE_ID'], false),
        'inspect' => route('projects.sites.units.inspect', [$project, 'SITE_ID', 'UNIT_ID'], false),
        'retire' => route('projects.sites.units.retire', [$project, 'SITE_ID', 'UNIT_ID'], false),
        'reactivate' => route('projects.sites.units.reactivate', [$project, 'SITE_ID', 'UNIT_ID'], false),
    ];
    $today = now('Asia/Manila')->toDateString();
    $actor = auth('web')->user();
@endphp

@vite('resources/js/project-sites-units.js')

<section class="project-inventory project-sites-units" data-sites-units="{{ json_encode($routes, JSON_THROW_ON_ERROR) }}"
    data-project-name="{{ $project->project_name }}" data-commodity="{{ $project->commodity?->name }}"
    data-system="{{ $project->production_system }}" data-actor="{{ trim($actor->first_name.' '.$actor->last_name) }}">
    <header class="site-workspace-bar" data-site-controls hidden>
        <nav class="admin-record-tabs" aria-label="Sites &amp; Units views">
            <a href="?tab=sites&amp;section=installation" data-site-view="installation">Installation</a>
            <a href="?tab=sites&amp;section=units" data-site-view="units">Production Units</a>
        </nav>
        <div class="site-picker">
            <label for="project-site-choice">Project site</label>
            <select id="project-site-choice" data-site-select></select>
        </div>
    </header>
    <p data-site-success role="status" class="inventory-notice inventory-success" hidden></p>
    <div class="inventory-notice inventory-warning" data-site-pending hidden>
        The previous submission is awaiting confirmation.
        <button type="button" class="workspace-button workspace-button-secondary" data-site-resume>Review submission</button>
    </div>
    <p data-site-state role="status">Loading project sites…</p>
    <button type="button" data-site-reload class="workspace-button workspace-button-secondary" hidden>Reload workspace</button>

    <section class="site-workspace-content" data-installation-view hidden>
        <section class="inventory-panel site-record" aria-labelledby="installation-progress-title">
            <header class="inventory-heading">
                <div><h2 id="installation-progress-title">Installation Progress</h2><p data-installation-site></p></div>
                <div class="inventory-actions" data-installation-actions></div>
            </header>
            <dl class="inventory-metrics site-facts" data-installation-facts></dl>
        </section>
        <p class="inventory-notice inventory-info">Existing usable sites can proceed directly to production unit registration.</p>
        <section class="inventory-panel" data-installation-history hidden>
            <header><h3>Installation History</h3><p>Newest event dates first</p></header>
            <div data-installation-rows></div>
        </section>
    </section>

    <section class="site-workspace-content" data-unit-view hidden>
        <header class="inventory-heading">
            <div><h2>Production Units</h2><p data-unit-site></p></div>
            <button type="button" class="workspace-button" data-register-unit hidden>Register Production Unit</button>
        </header>
        <dl class="inventory-metrics site-unit-counts" data-unit-counts></dl>
        <section class="inventory-panel" aria-label="Production unit list">
            <header>
                <form class="site-unit-filters" data-unit-filters>
                    <label>Unit label<input type="search" name="q" maxlength="100" placeholder="Search units"></label>
                    <label>Unit status
                        <select name="status">
                            <option value="">All statuses</option>
                            @foreach (\App\Models\ProjectUnitStatus::cases() as $status)
                                <option value="{{ $status->value }}">{{ $status->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="workspace-button workspace-button-secondary">Apply filters</button>
                </form>
            </header>
            <div data-unit-rows aria-live="polite"></div>
        </section>
    </section>

    <dialog class="inventory-dialog site-unit-details" aria-labelledby="unit-detail-title" data-unit-detail>
        <header class="inventory-dialog-header">
            <div><h2 tabindex="-1" id="unit-detail-title"></h2><p data-detail-site></p></div>
            <button type="button" class="workspace-button workspace-button-secondary" data-close-detail>Close</button>
        </header>
        <div class="inventory-dialog-body">
            <dl class="inventory-metrics" data-detail-facts></dl>
            <div class="inventory-actions" data-detail-actions></div>
            <p class="inventory-notice inventory-success" data-detail-success role="status" hidden></p>
            <section class="inventory-panel" data-inspection-history hidden>
                <header><h3>Inspection History</h3></header>
                <div data-inspection-rows aria-live="polite"></div>
            </section>
        </div>
    </dialog>

    <dialog class="inventory-dialog site-action-dialog" aria-labelledby="site-action-title" data-site-editor>
        <header class="inventory-dialog-header">
            <div><h2 tabindex="-1" id="site-action-title"></h2><p>{{ $project->project_name }}</p></div>
        </header>
        <form data-site-form>
            @csrf
            <div class="inventory-dialog-body">
                <div class="inventory-notice inventory-error" id="site-form-errors" tabindex="-1" role="alert" hidden></div>
                <dl class="inventory-metrics inventory-form-summary" data-editor-facts></dl>
                <fieldset data-editor-installation hidden disabled>
                    <label>Actual event date<input name="event_on" type="date" min="0001-01-01" max="{{ $today }}" required></label>
                </fieldset>
                <fieldset data-editor-fallback hidden disabled>
                    <label>Why is the Secretary unavailable?<textarea name="fallback_reason" maxlength="2000" rows="2" required></textarea></label>
                </fieldset>
                <fieldset data-editor-fo hidden disabled>
                    <label>Why is the assigned Field Officer unavailable?<textarea name="fo_unavailable_reason" maxlength="2000" rows="2" required></textarea></label>
                </fieldset>
                <fieldset data-editor-registration hidden disabled>
                    <label>Unit label<input name="label" maxlength="100" required></label>
                    <label>Unit type<select name="unit_type" required></select></label>
                </fieldset>
                @include('projects.unit-dimensions', ['historical'=>false])
                <fieldset data-editor-inspection hidden disabled>
                    <label><span data-editor-inspection-date>Actual inspection date</span><input name="inspected_on" type="date" min="0001-01-01" max="{{ $today }}" required></label>
                    <label><span data-editor-findings>Inspection findings</span><textarea name="findings" maxlength="2000" rows="4" required></textarea></label>
                    <label class="inventory-confirm"><input type="checkbox" required><span data-editor-confirm></span></label>
                </fieldset>
                <p class="inventory-notice inventory-info" data-editor-notice></p>
            </div>
            <footer class="inventory-dialog-footer">
                <button type="button" class="workspace-button workspace-button-secondary" data-close-editor>Cancel</button>
                <button type="button" class="workspace-button workspace-button-secondary" data-reconcile-write hidden>Check current records</button>
                <button type="submit" class="workspace-button" data-submit-site></button>
            </footer>
        </form>
    </dialog>

    <noscript>
        <p>Enable JavaScript to select a site and use installation and inspection actions.</p>
        @include('projects.overview-records')
    </noscript>
</section>
