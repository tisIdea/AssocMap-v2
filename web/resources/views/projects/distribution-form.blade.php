@php
    $sale = $kind === 'sales';
    $suffix = $kind.'-'.$harvest->id.'-'.($distribution?->id ?? 'new');
    $route = 'projects.production.'.$kind;
    $start = $harvest->harvest_date->toDateString();
@endphp
<form method="POST" action="{{ $distribution ? route($route.'.update', [$project, $harvest, $distribution]) : route($route, [$project, $harvest]) }}" class="admin-project-form">
    @csrf
    @if ($distribution) @method('PUT') @endif
    @if ($sale)
        <x-admin.project-field name="sale_date" :id="'date-'.$suffix" label="Sale date" type="date" :min="$start" :value="$distribution?->sale_date->toDateString()" required />
        <x-admin.project-field name="quantity_sold" :id="'quantity-'.$suffix" label="Sold weight (kg)" type="number" min="0.01" step="0.01" :value="$distribution?->quantity_sold" required />
        <x-admin.project-field name="unit_price" :id="'price-'.$suffix" label="Price per kg (PHP)" type="number" min="0" step="0.01" :value="$distribution?->unit_price" required />
    @else
        <x-admin.project-field name="used_on" :id="'date-'.$suffix" label="Date used" type="date" :min="$start" :value="$distribution?->used_on->toDateString()" required />
        <x-admin.project-field name="quantity_used" :id="'quantity-'.$suffix" label="Weight used (kg)" type="number" min="0.01" step="0.01" :value="$distribution?->quantity_used" required />
        <x-admin.project-field name="purpose" :id="'purpose-'.$suffix" label="Purpose" maxlength="150" :value="$distribution?->purpose" required />
    @endif
    <button class="workspace-button">Save {{ strtolower($label) }}</button>
</form>
