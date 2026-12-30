@php($assignmentStart = $project->association->currentFieldAssignment->starts_on)
<template data-visit-template="record" data-title="Record Project Visit">
    <form class="continuation-form" method="post" action="{{ route('field-officer.projects.visits.store', $project, false) }}" data-visit-form>
        @csrf
        <div class="inventory-dialog-body">
            <dl class="admin-record-facts continuation-facts">
                <div><dt>Project</dt><dd>{{ $project->project_name }}</dd></div>
                <div><dt>Association</dt><dd>{{ $project->association->name }}</dd></div>
                <div><dt>Assigned Field Officer</dt><dd>{{ $officerName($officer) }}</dd></div>
                <div><dt>Project status</dt><dd><x-project-status :status="$project->workflow_status" /></dd></div>
            </dl>
            <div class="inventory-notice inventory-info">Submitted visit reports are visible to the System Administrator and authorized association members. Avoid including confidential personal information.</div>
            <div class="inventory-notice inventory-error" role="alert" tabindex="-1" data-visit-validation hidden></div>
            <fieldset class="continuation-fields" data-visit-fields>
                <legend class="sr-only">Visit report fields</legend>
                <small class="admin-record-note" data-visit-date-hint>Choose a visit date from the start of your current assignment ({{ $assignmentStart->format('M j, Y') }}) through today.</small>
                <div class="continuation-columns">
                    <label>Visit date (Manila)
                        <input name="visit_date" type="date" required min="{{ $assignmentStart->toDateString() }}" max="{{ $today }}">
                    </label>
                    <label>Follow-up date (optional)<input name="follow_up_date" type="date" min="0001-01-01" max="9999-12-31"></label>
                </div>
                <label>Observations<textarea name="observations" rows="4" maxlength="4000" required placeholder="Observed minor net damage in Cage 02. The remaining cages are operational."></textarea></label>
                <label>Recommendations<textarea name="recommendations" rows="4" maxlength="4000" required placeholder="Replace the damaged net and inspect the remaining production units."></textarea></label>
            </fieldset>
        </div>
        <footer class="inventory-dialog-footer">
            <button type="button" class="workspace-button workspace-button-secondary" data-continuation-close>Cancel</button>
            <button type="submit" class="workspace-button">Review Visit Report</button>
        </footer>
    </form>
</template>

<dialog class="inventory-dialog project-visit-review" aria-labelledby="visit-review-title" data-visit-review>
    <header class="inventory-dialog-header"><h2 id="visit-review-title" tabindex="-1">Review Visit Report</h2></header>
    <div class="inventory-dialog-body">
        <dl class="admin-record-facts continuation-facts">
            <div><dt>Project</dt><dd>{{ $project->project_name }}</dd></div>
            <div><dt>Association</dt><dd>{{ $project->association->name }}</dd></div>
            <div><dt>Field Officer</dt><dd>{{ $officerName($officer) }}</dd></div>
            <div><dt>Visit date</dt><dd data-visit-value="visit_date"></dd></div>
            <div><dt>Follow-up date</dt><dd data-visit-value="follow_up_date"></dd></div>
        </dl>
        <section class="continuation-detail"><h3>Observations</h3><p data-visit-value="observations"></p></section>
        <section class="continuation-detail"><h3>Recommendations</h3><p data-visit-value="recommendations"></p></section>
        <p class="inventory-notice inventory-warning" role="alert" tabindex="-1" data-visit-confirm-error hidden></p>
    </div>
    <footer class="inventory-dialog-footer">
        <button type="button" class="workspace-button workspace-button-secondary" data-visit-back>Back to Edit</button>
        <button type="button" class="workspace-button" data-visit-confirm>Confirm and Save</button>
    </footer>
</dialog>
