@use('App\Services\StockingMaterial')

<form method="POST" action="{{ $selected ? route('field-officer.projects.deliveries.update', [$project, $selected->id]) : route('field-officer.projects.deliveries.store', $project) }}" class="admin-project-form">
    @csrf
    @if ($selected)
        @method('PUT')
    @else
        <input type="hidden" name="receipt_key" value="{{ old('receipt_key', (string) Str::uuid()) }}">
    @endif
    <input type="hidden" name="input_plan" value="1">
    <x-admin.project-field name="item" label="Input provided" :value="$selected?->item" :readonly="$selected?->from_approval" maxlength="150" required />
    <x-admin.project-field name="quantity" id="planned-quantity" label="Planned quantity" type="number" :value="$selected?->quantity"
        :readonly="$selected?->from_approval" min="0.01" step="0.01" required />
    <x-admin.project-field name="unit" label="Unit of measure" :value="$selected?->unit" :readonly="$selected?->from_approval" maxlength="50" required />
    <x-admin.project-field name="scheduled_on" label="Scheduled delivery date" type="date" :value="$selected?->scheduled_on" required />
    @if ($selected?->from_approval)
        <input type="hidden" name="stock_type" value="{{ StockingMaterial::formValue($selected->stock_type) }}">
    @endif
    <x-admin.project-field name="stock_type" label="Stocking material" type="select" :disabled="$selected?->from_approval">
        <option value="">Other input (feed, equipment, or supplies)</option>
        <option value="fingerlings" @selected(old('stock_type', $selected?->stock_type) === 'fingerlings')>Fingerlings</option>
        <option value="seaweed_propagules" @selected(StockingMaterial::formValue(old('stock_type', $selected?->stock_type)) === 'seaweed_propagules')>Seaweed propagules</option>
    </x-admin.project-field>
@include('field-officer.receiving-site-field')
    <x-admin.project-field name="location" label="Location" :value="$selected?->location" maxlength="255" />
    <x-admin.project-field name="is_required" label="Required for project closure" type="select">
        <option value="1" @selected((bool) old('is_required', $selected?->is_required ?? true))>Yes</option>
        <option value="0" @selected(! old('is_required', $selected?->is_required ?? true))>No</option>
    </x-admin.project-field>
    @if ($selected)
        <x-admin.project-field name="status" label="Input status" type="select">
            @foreach (['scheduled', 'cancelled'] as $status)
                <option value="{{ $status }}" @selected(old('status', $selected->status) === $status)>{{ ucfirst($status) }}</option>
            @endforeach
        </x-admin.project-field>
    @else
        <input type="hidden" name="status" value="scheduled">
    @endif
    <button class="workspace-button">{{ $selected ? 'Save scheduled input' : 'Schedule input' }}</button>
</form>
