@inject('projectStatus', 'App\Services\Project\ProjectStatusGuard')

@php
    $actor = auth('web')->user();
    $role = $actor->recognizedRole();
    $canWrite = $projectStatus->allowsInputs($project) && ! \App\Http\Middleware\DevelopmentPreview::enabled(request());
    $canRevise = $projectStatus->allows($project, 'inventory_change') && ! \App\Http\Middleware\DevelopmentPreview::enabled(request());
    $canRecord = $canWrite && $actor->can('recordInput', $project)
        && ! \App\Services\Project\FallbackContext::fieldOfficerBlocked($actor, $project, \App\Models\AssociationPosition::Secretary);
    $categories = collect(\App\Models\ProjectInputCategory::cases())->mapWithKeys(fn ($category) => [
        $category->value => Str::headline($category->value),
    ]);
    $inventoryConfig = [
        'inventory' => route('projects.inputs', $project, false),
        'history' => route('projects.inputs.receipts', [$project, 'INPUT_ID'], false),
        'record' => route('projects.inputs.receipts.store', [$project, 'INPUT_ID'], false),
        'additional' => route('projects.inputs.additional', $project, false),
        'correct' => route('projects.inputs.receipts.correct', [$project, 'INPUT_ID', 'RECEIPT_ID'], false),
        'revision' => route('projects.inputs.receipts.revise', [$project, 'INPUT_ID', 'RECEIPT_ID', 'ACTION'], false),
        'canReview' => $canRevise && $actor->can('reviewExcess', $project),
        'canRevise' => $canRevise && $actor->can('reviseInventory', $project),
        'canRecord' => $canRecord,
        'canViewHistory' => $actor->can('viewInputInventory', $project),
        'fallback' => $canRevise && ($role !== \App\Models\AccountRole::AssociationMember
            || app(\App\Services\AssociationAccountAccess::class)->coversVacancy($actor, $project->association_id, \App\Models\AssociationPosition::Secretary)),
        'foReason' => $canRecord && $role === \App\Models\AccountRole::Admin && $project->association->currentFieldAssignment !== null,
        'categories' => $categories,
        'initial' => $records->currentPage() === 1 ? $records->toArray() : null,
    ];
    $canEdit = $canRecord || $inventoryConfig['canReview'] || $inventoryConfig['canRevise']
        || ($canRevise && $actor->can('correctEntry', $project));
    $today = now('Asia/Manila')->toDateString();
@endphp

@vite('resources/js/project-inventory.js')

<section class="project-inventory" data-project-inventory="{{ json_encode($inventoryConfig, JSON_THROW_ON_ERROR) }}">
    <header class="inventory-heading">
        <div>
            <h2>Inputs and Inventory</h2>
            <p>Track SAAD-approved deliveries and association-funded inputs.</p>
        </div>
        @if ($canRecord)
            <button type="button" class="workspace-button" data-add-input disabled>Add Association-Funded Input</button>
        @endif
    </header>
    @if (! $canEdit)
        <p class="inventory-notice inventory-info">You have read-only access. Open Receipt History to see deliveries and corrections for each input.</p>
    @elseif (! $canWrite)
        <p class="workspace-notice">New deliveries and purchases are paused. Use Receipt History to review or correct existing inventory.</p>
    @endif

    <p class="inventory-notice inventory-success" role="status" data-inventory-success hidden></p>
    <div class="inventory-notice inventory-warning" data-pending-operation hidden>
        A receipt submission is awaiting confirmation.
        <button type="button" class="workspace-button workspace-button-secondary" data-resume-operation>Review and retry</button>
    </div>
    <div data-inventory-state role="status">Loading inventory…</div>
    <button type="button" class="workspace-button workspace-button-secondary" data-retry-inventory hidden>Reload inventory</button>

    <div class="inventory-content" data-inventory-content hidden>
        <section aria-labelledby="inventory-summary-label">
            <h3 id="inventory-summary-label">SAAD delivery summary</h3>
            <dl class="inventory-metrics" data-inventory-summary></dl>
        </section>

        <section class="inventory-panel" aria-labelledby="saad-inventory-title">
            <header>
                <h3 id="saad-inventory-title">SAAD-Approved Inputs</h3>
                <div class="inventory-filters">
                    <label>Search<input type="search" placeholder="Search SAAD inputs" data-input-search></label>
                    <label>Category
                        <select data-input-category>
                            <option value="">All categories</option>
                            @foreach ($categories as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Receipt status
                        <select data-input-status>
                            <option value="">All statuses</option>
                            <option value="not_received">Not Received</option>
                            <option value="partially_received">Partially Received</option>
                            <option value="fully_received">Fully Received</option>
                            <option value="excess_received">Excess Received</option>
                            <option value="voided">Voided</option>
                        </select>
                    </label>
                </div>
            </header>
            <div data-inventory-saad></div>
        </section>

        <section class="inventory-panel" aria-labelledby="association-inventory-title">
            <header>
                <h3 id="association-inventory-title">Association-Funded Inputs</h3>
                <p>Association-funded receipts are tracked separately from SAAD delivery accomplishment.</p>
            </header>
            <div data-inventory-association></div>
        </section>
    </div>

    <noscript>
        <p>Enable JavaScript to search inventory and use receipt actions.</p>
        @include('projects.overview-list', ['heading' => 'Input balances', 'items' => $records, 'type' => 'inputs', 'empty' => 'No inputs have been recorded.'])
    </noscript>

    <dialog class="inventory-dialog inventory-history" aria-labelledby="receipt-history-title" data-receipt-history>
        <header class="inventory-dialog-header">
            <div>
                <h2 id="receipt-history-title" tabindex="-1">Receipt History</h2>
                <p data-history-input></p>
            </div>
            <button type="button" class="workspace-button workspace-button-secondary" data-close-history>Close</button>
        </header>
        <div class="inventory-dialog-body">
            <p class="inventory-notice inventory-success" role="status" data-history-success hidden></p>
            <div data-history-state role="status"></div>
            <button type="button" class="workspace-button workspace-button-secondary" data-retry-history hidden>Reload history</button>
            <div data-history-content></div>
        </div>
    </dialog>

    @if ($canEdit)
    <dialog class="inventory-dialog inventory-drawer" aria-labelledby="receipt-editor-title" data-receipt-editor>
        <header class="inventory-dialog-header">
            <div>
                <h2 id="receipt-editor-title" tabindex="-1" data-receipt-editor-title></h2>
                <p data-editor-subtitle></p>
                <p class="admin-record-note"><span class="project-required">*</span> Required field</p>
            </div>
        </header>
        <form data-receipt-form>
            @csrf
            <div class="inventory-dialog-body">
                <div class="inventory-notice inventory-error" tabindex="-1" role="alert" data-form-errors hidden></div>
                <div class="inventory-original" data-original-receipt hidden></div>
                <dl class="inventory-metrics inventory-form-summary" data-receipt-summary hidden></dl>
                <fieldset data-new-input-fields hidden disabled>
                    <legend>Input Information</legend>
                    <label>Item name<input name="item" maxlength="150" required></label>
                    <div class="inventory-form-grid">
                        <label>Input category
                            <select name="category" required>
                                <option value="">Select a category</option>
                                @foreach ($categories as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Unit of measurement<input name="unit" maxlength="50" required></label>
                    </div>
                </fieldset>
                <fieldset data-receipt-fields>
                    <legend data-receipt-legend>Delivery Receipt</legend>
                    <div class="inventory-form-grid">
                        <label><span data-quantity-label>Quantity received</span><input name="quantity" inputmode="decimal" pattern="[0-9]{1,13}(\.[0-9]{1,3})?" title="Enter up to 13 whole digits and 3 decimal places." required></label>
                        <label>Delivery date<input name="received_on" type="date" min="0001-01-01" max="{{ $today }}" required></label>
                    </div>
                    <label>Receiver's full name<input name="receiver_name" maxlength="150" required></label>
                </fieldset>
                <fieldset data-fallback-fields hidden disabled>
                    <legend>Secretary Fallback</legend>
                    <label>Why is the Secretary unavailable?<textarea name="fallback_reason" rows="2" maxlength="2000" required></textarea></label>
                    @if ($inventoryConfig['foReason'])
                        <label>Why is the assigned Field Officer unavailable?<textarea name="fo_unavailable_reason" rows="2" maxlength="2000" required></textarea></label>
                    @endif
                </fieldset>
                <fieldset data-explanation-fields hidden disabled>
                    <label>Explain the excess for direct acceptance<textarea name="excess_explanation" rows="2" maxlength="2000" required></textarea></label>
                </fieldset>
                <fieldset data-correction-fields hidden disabled>
                    <label><span data-reason-label>Reason for correction</span><textarea name="reason" rows="3" maxlength="2000" required></textarea></label>
                </fieldset>
                <div class="inventory-notice" data-editor-notice></div>
                <p class="inventory-notice inventory-warning" role="status" data-excess-warning hidden>This delivery exceeds the remaining approval. {{ $inventoryConfig['canReview'] ? 'Explain the excess to accept it directly.' : 'Only the excess will be held for Field Officer review.' }}</p>
                <fieldset data-confirm-fields>
                    <label class="inventory-confirm">
                        <input type="checkbox" data-confirm-receipt required>
                        <span>I confirm that the information above is accurate.</span>
                    </label>
                </fieldset>
                <p class="inventory-recorder" data-recorder>Signed-in recorder <strong>{{ trim($actor->first_name.' '.$actor->last_name) }}</strong></p>
            </div>
            <footer class="inventory-dialog-footer">
                <button type="button" class="workspace-button workspace-button-secondary" data-close-editor>Cancel</button>
                <button type="submit" class="workspace-button" data-save-receipt>Confirm Receipt</button>
            </footer>
        </form>
    </dialog>
    @endif
</section>
