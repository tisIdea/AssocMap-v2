<dialog id="training-create" class="inventory-dialog inventory-drawer training-drawer" aria-labelledby="training-create-title" data-training-offline-dialog>
    <header class="training-heading">
        <div><h2 id="training-create-title">{{ isset($listUrl) ? 'Schedule Training' : 'Schedule training' }}</h2><p>Single-day session in Philippine Time.</p></div>
        <button type="button" @isset($listUrl) class="workspace-button workspace-button-secondary" @endisset data-training-close>Close</button>
    </header>
    <form method="POST" @isset($listUrl) action="{{ route('projects.training-sessions.store', $project) }}" @endisset
        data-training-form data-training-create data-refresh="{{ route($calendarRoute, $calendarParams) }}">
        @csrf
        <fieldset data-training-fields>
            @if (isset($listUrl))
                <dl class="training-facts" data-training-context>
                    <div><dt>Association</dt><dd>{{ $project->association->name }}</dd></div>
                    <div><dt>Project</dt><dd>{{ $project->project_name }}</dd></div>
                </dl>
                <p class="training-notice">Date and time cannot be changed after scheduling. Schedule each training day separately.</p>
            @else
                <p class="training-notice">For multi-day training, schedule each day separately.</p>
                <div class="training-field-pair">
                    <label>Association
                        <select data-training-association>
                            @foreach ($associations->whereIn('id', $eligible->pluck('association_id')) as $association)
                                <option value="{{ $association->id }}" @selected(($project?->association_id ?? ($filters['association'] ?? null)) === $association->id)>{{ $association->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Linked project
                        <select data-training-project required>
                            @foreach ($eligible as $option)
                                <option value="{{ $option->id }}" data-association="{{ $option->association_id }}"
                                    data-action="{{ route('projects.training-sessions.store', $option) }}" @selected($project?->id === $option->id)>{{ $option->project_name }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            @endif
            @include('workspaces.training-fields', ['record' => null])
        </fieldset>
        <section data-training-review hidden aria-labelledby="training-review-title">
            <h3 id="training-review-title" tabindex="-1">Review training details</h3>
            <dl class="training-facts" data-training-summary></dl>
            <p class="training-notice">The date and time are fixed after saving. To replace this session, cancel before the training day and schedule a new session at least seven calendar days ahead.</p>
        </section>
        @include('workspaces.training-feedback')
        <footer class="training-form-actions">
            <button type="button" @isset($listUrl) class="workspace-button workspace-button-secondary" @endisset data-training-back hidden>Back</button>
            <button type="button" @isset($listUrl) class="workspace-button workspace-button-secondary" @endisset data-training-close>Cancel</button>
            <button type="submit" class="workspace-button" data-training-submit data-confirm-label="Schedule training">Review details</button>
        </footer>
    </form>
</dialog>
