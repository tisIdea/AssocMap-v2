<section id="receipt-form" class="workspace-card admin-record-panel" aria-labelledby="receipt-heading">
    <h2 id="receipt-heading">{{ $editReceipt ? 'Edit receipt' : 'Confirm receipt' }}</h2>
    <form method="POST" enctype="multipart/form-data" class="admin-project-form"
        action="{{ $editReceipt ? route('field-officer.projects.receipts.update', [$project, $selected->id, $editReceipt->id]) : route('field-officer.projects.receipts.store', [$project, $selected->id]) }}">
        @csrf
        @if ($editReceipt)
            @method('PATCH')
        @else
            <input type="hidden" name="submission_id" value="{{ $submission->id }}">
            <p>Received by {{ $submission->receiver_name }}</p>
            @if ($evidence->isNotEmpty())
                <ul>
                    @foreach ($evidence as $photo)
                        <li><a href="{{ route('projects.receipt-submission-photos.show', [$project, $photo->id]) }}">Proof photo {{ $photo->position }}</a></li>
                    @endforeach
                </ul>
            @endif
        @endif
        <x-admin.project-field name="delivered_on" label="Actual delivery date" type="date" :value="$editReceipt?->delivered_on" :readonly="$editReceipt !== null"
            :max="now('Asia/Manila')->toDateString()" required />
        <x-admin.project-field name="quantity" id="received-quantity" label="Quantity received" type="number" :value="$editReceipt?->quantity" min="0.01" step="0.01"
            :help="'Unit of measure: '.$selected->unit" required />
        @if (! $editReceipt && $selected->stock_type !== null)
            <x-admin.project-field name="cycle_selection" label="Production cycle" type="select" required>
                <option value="">Choose a production cycle</option>
                <option value="new" @selected(old('cycle_selection') === 'new')>Start a new cycle</option>
                @if ($cycleOptions->isNotEmpty())
                    <optgroup label="Add to an existing cycle">
                        @foreach ($cycleOptions as $cycle)
                            <option value="{{ $cycle->id }}" @selected(in_array(old('cycle_selection'), [$cycle->id, (string) $cycle->id], true))>Cycle {{ $cycle->id }} started {{ $cycle->started_on }}</option>
                        @endforeach
                    </optgroup>
                @endif
            </x-admin.project-field>
        @endif
        @php($photoCount = $editReceipt?->photos->count() ?? 0)
        @if ($editReceipt && $editReceipt->receiver_name === null && $photoCount < 5)
            <div class="admin-field">
                <label for="receipt-photos">Proof of delivery photos (optional)</label>
                <input id="receipt-photos" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple aria-describedby="receipt-photo-help">
                <p id="receipt-photo-help">Add up to {{ 5 - $photoCount }} {{ Str::plural('photo', 5 - $photoCount) }}. JPEG, PNG, or WebP, up to 5 MB each.</p>
            </div>
        @elseif ($photoCount === 5)
            <p>This receipt has five proof photos.</p>
        @endif
        <button class="workspace-button">Save receipt</button>
    </form>
</section>
