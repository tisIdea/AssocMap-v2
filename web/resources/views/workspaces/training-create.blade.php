<dialog id="training-create" class="inventory-dialog inventory-drawer training-drawer" aria-labelledby="training-create-title" data-training-offline-dialog>
    <header class="training-heading">
        <div><h2 id="training-create-title">Schedule training</h2><p>Single-day session in Philippine Time.</p></div>
        <button type="button" data-training-close>Close</button>
    </header>
    <form method="POST" data-training-form data-training-create data-refresh="{{ route($calendarRoute, $calendarParams) }}">
        @csrf
        <fieldset data-training-fields>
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
            @include('workspaces.training-fields', ['record' => null])
            <div class="training-field-pair">
                <label>Scheduled date
                    <input type="date" name="scheduled_on" min="{{ $earliest }}" max="9999-12-31" aria-describedby="training-earliest" required>
                    <small id="training-earliest">Earliest date {{ \Carbon\CarbonImmutable::parse($earliest)->format('M j, Y') }}</small>
                </label>
                <label>Time (PHT)<input type="time" name="scheduled_time" required></label>
            </div>
        </fieldset>
        <section data-training-review hidden aria-labelledby="training-review-title">
            <h3 id="training-review-title" tabindex="-1">Review training details</h3>
            <dl class="training-facts" data-training-summary></dl>
            <p class="training-notice">The date and time are fixed after saving. To replace this session, cancel before the training day and schedule a new session at least seven calendar days ahead.</p>
        </section>
        @include('workspaces.training-feedback')
        <footer class="training-form-actions">
            <button type="button" data-training-back hidden>Back</button>
            <button type="button" data-training-close>Cancel</button>
            <button type="submit" class="workspace-button" data-training-submit data-confirm-label="Schedule training">Review details</button>
        </footer>
    </form>
</dialog>
