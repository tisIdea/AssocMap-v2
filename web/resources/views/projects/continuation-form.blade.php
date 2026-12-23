@php
    $today = now('Asia/Manila')->toDateString();
    $report = $mode === 'report';
    $assessment = $mode === 'assess';
    $resolution = $mode === 'resolve';
    $completion = $mode === 'complete';
    $action = $report ? route('projects.issues.store', $project, false)
        : (($assessment || $resolution) ? route('projects.issues.'.$mode, [$project, $issue['id']], false)
        : route('projects.status.'.$mode, $project, false));
    $evidenceKb = config('project-workflow.evidence_max_kb');
@endphp

<form class="continuation-form" action="{{ $action }}" method="post" data-expected="{{ $report ? 201 : 204 }}"
    @if ($report) enctype="multipart/form-data" @endif>
    @csrf
    <div class="inventory-dialog-body">
        <div class="inventory-notice inventory-error" role="alert" tabindex="-1" data-continuation-errors hidden></div>
        <fieldset class="continuation-fields" data-continuation-fields>
            <legend class="sr-only">{{ $label }}</legend>
            @if ($report)
                <div class="inventory-notice inventory-info">
                    Reporting a general concern leaves site condition and production loss records unchanged.
                    <div class="continuation-help-links">
                        @if (isset($tabs['production']))
                            <a href="{{ route($showRoute, ['project' => $project, 'tab' => 'production']) }}">Production loss</a>
                        @endif
                        @if (isset($tabs['sites']))
                            <a href="{{ route($showRoute, ['project' => $project, 'tab' => 'sites']) }}">Site condition</a>
                        @endif
                    </div>
                </div>
                <div class="continuation-columns">
                    <label>Category
                        <select required name="category">
                            <option value="">Select category</option>
                            @foreach (\App\Services\Project\Issues::CATEGORIES as $category)
                                <option value="{{ $category }}">{{ Str::headline($category) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Incident date (Manila)<input required type="date" name="incident_on" min="0001-01-01" max="{{ $today }}"></label>
                </div>
                <label>Title (up to 150 characters)<input required name="title" maxlength="150"></label>
                <label>Description (up to 2,000 characters)<textarea required name="description" rows="4" maxlength="2000"></textarea></label>
                <div class="continuation-reference" data-continuation-reference="{{ route('projects.issues.index', $project, false) }}">
                    <label>Related project record (optional)
                        <select data-reference-type>
                            <option value="">No linked record</option>
                            @foreach (\App\Services\Project\Issues::REFERENCE_LABELS as $key => $referenceLabel)
                                <option value="{{ $key }}">{{ $referenceLabel }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div data-reference-results hidden>
                        <label>Choose a record<select data-reference-choice></select></label>
                        <div class="inventory-actions">
                            <button class="workspace-button workspace-button-secondary" data-reference-previous type="button">Previous</button>
                            <button class="workspace-button workspace-button-secondary" data-reference-next type="button">Next</button>
                            <button class="workspace-button workspace-button-secondary" data-reference-retry type="button" hidden>Retry loading</button>
                        </div>
                    </div>
                    <p role="status" data-reference-state></p>
                </div>
                <fieldset class="continuation-photos" data-continuation-photos data-max-bytes="{{ $evidenceKb * 1024 }}">
                    <legend>Private photos (optional)</legend>
                    <p>Up to five distinct JPG, PNG or WebP photos, {{ $evidenceKb / 1024 }} MiB per file.</p>
                    <div class="continuation-columns">
                        <label>Choose photo files<input type="file" aria-label="Choose photo files" multiple accept="image/jpeg,image/png,image/webp" data-photo-files></label>
                        <label>Use camera<input type="file" aria-label="Use camera" capture="environment" accept="image/jpeg,image/png,image/webp" data-photo-camera></label>
                    </div>
                    <p role="status" data-photo-state></p>
                    <ul data-photo-list></ul>
                </fieldset>
            @elseif ($assessment)
                <p class="inventory-notice inventory-info">The issue stays Open after assessment. Critical severity flags it for Admin review.</p>
                <label>Severity
                    <select name="severity" required>
                        <option value="">Select severity</option>
                        @foreach (\App\Models\ProjectIssueSeverity::cases() as $severity)
                            <option value="{{ $severity->value }}" @selected($issue['severity'] === $severity)>{{ $severity->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Corrective action<textarea rows="3" name="corrective_action" required maxlength="2000">{{ $issue['corrective_action'] }}</textarea></label>
                <label>Follow-up<textarea rows="3" name="follow_up" required maxlength="2000">{{ $issue['follow_up'] }}</textarea></label>
            @elseif ($resolution)
                <p class="inventory-notice inventory-warning">The resolved issue becomes read-only. Any site damage, unit status, cycle status and project suspension stay in effect.</p>
                <label>Resolution date (Manila)<input type="date" name="resolved_on" required min="{{ $issue['incident_on']->toDateString() }}" max="{{ $today }}"></label>
                <label>Resolution<textarea rows="4" name="resolution" required maxlength="2000"></textarea></label>
            @else
                @if ($completion)
                    <p class="inventory-notice inventory-warning">Completing the project makes its records read-only.</p>
                    @if ($continuation['flags']['unresolved'])
                        <p class="inventory-notice inventory-warning">Open issues will remain in the project history.</p>
                    @endif
                    <label class="continuation-checkbox"><input type="checkbox" name="bfar_confirmed" value="1" required> BFAR has confirmed graduation</label>
                @elseif ($mode === 'suspend')
                    <p class="inventory-notice inventory-warning">Suspension pauses new stocking. Authorized issue work and eligible harvests from existing cycles can continue.</p>
                @else
                    <p class="inventory-notice inventory-info">The project resumes as Ongoing if it has non-voided cycle history, or Not Started if it has none.</p>
                @endif
                <label>{{ $completion ? 'Actual end date' : 'Effective date' }} (Manila)
                    <input type="date" name="{{ $completion ? 'actual_end_on' : 'effective_on' }}" required min="0001-01-01" max="{{ $today }}">
                </label>
                <label>Reason<textarea rows="4" name="reason" required maxlength="2000"></textarea></label>
            @endif
        </fieldset>
    </div>
    <footer class="inventory-dialog-footer">
        <button class="workspace-button workspace-button-secondary" type="button" data-continuation-cancel="{{ ($assessment || $resolution) ? 'detail' : '' }}">Cancel</button>
        <button class="workspace-button" type="submit" data-continuation-submit>{{ $label }}</button>
    </footer>
</form>
