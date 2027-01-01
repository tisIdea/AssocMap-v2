@php
    $routes = [
        'sites' => route('projects.sites.index', $project, false),
        'installations' => route('projects.sites.installations', [$project, 'SITE_ID'], false),
        'units' => route('projects.sites.units', [$project, 'SITE_ID'], false),
        'inspections' => route('projects.sites.units.inspections', [$project, 'SITE_ID', 'UNIT_ID'], false),
        'readiness' => route('projects.sites.production-readiness', [$project, 'SITE_ID'], false),
        'damage' => route('projects.sites.damage', [$project, 'SITE_ID'], false),
        'damageIssues' => route('projects.sites.damage.issues', [$project, 'SITE_ID'], false),
        'reportDamage' => route('projects.sites.damage.store', [$project, 'SITE_ID'], false),
        'clearDamage' => route('projects.sites.damage.clear', [$project, 'SITE_ID'], false),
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
        <nav class="workspace-tabs" aria-label="Sites &amp; Units views">
            <a href="?tab=sites&amp;section=readiness" data-site-view="readiness">Site Readiness</a>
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

    <section class="site-workspace-content" data-readiness-view hidden>
        <section class="inventory-panel site-record" aria-labelledby="site-readiness-title">
            <header class="inventory-heading">
                <div><h2 id="site-readiness-title">Site Readiness</h2><p data-readiness-site></p></div>
                <div class="inventory-actions" data-readiness-actions></div>
            </header>
            <dl class="inventory-metrics site-facts" data-readiness-facts></dl>
            <p data-readiness-guidance></p>
        </section>
        <details class="inventory-panel site-damage-history" data-damage-history hidden>
            <summary>View Damage History</summary>
            <div data-damage-rows aria-live="polite"></div>
        </details>
        <details class="inventory-panel" data-installation-history hidden>
            <summary>Installation History</summary>
            <div data-installation-rows></div>
        </details>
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
                    <button type="submit" class="workspace-button">Apply filters</button>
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
                <div data-damage-state role="status" hidden></div>
                <fieldset data-editor-damage hidden disabled>
                    <label>Linked issue
                        <select name="issue_id" required></select>
                    </label>
                    <div data-damage-pages></div>
                    <label>Incident date (Manila)<input type="date" name="incident_on" readonly></label>
                    <label>Damage findings<textarea name="damage_findings" maxlength="2000" rows="4" required></textarea></label>
                </fieldset>
                <fieldset data-editor-clearance hidden disabled>
                    <input type="hidden" name="damage_id">
                    <label>Inspection date (Manila)<input name="clearance_date" type="date" max="{{ $today }}" required></label>
                    <label>Clearance findings<textarea name="clearance_findings" maxlength="2000" rows="4" required></textarea></label>
                    <label class="inventory-confirm"><input type="checkbox" name="satisfactory" value="1" required>I inspected this site and found the repairs satisfactory.</label>
                </fieldset>
                <fieldset data-editor-readiness hidden disabled>
                    <label>Site findings<textarea name="site_findings" maxlength="2000" rows="3" required></textarea></label>
                    <label class="inventory-confirm"><input type="checkbox" required>I confirm this site assessment.</label>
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
        <p>Enable JavaScript to select a site and review site readiness and production units.</p>
        @include('projects.overview-records')
    </noscript>
</section>
