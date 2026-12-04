@php
    $suffix = $harvest ? 'harvest-'.$harvest->id : 'cycle-'.$cycle->id;
@endphp
<form method="POST" action="{{ $harvest ? route('projects.production.harvests.update', [$project, $harvest]) : route('projects.production.harvests', $project) }}" class="admin-project-form">
    @csrf
    @if ($harvest) @method('PUT') @endif
    <input type="hidden" name="cycle_id" value="{{ $cycle->id }}">
    <input type="hidden" name="unit" value="kg">
    <x-admin.project-field name="harvest_date" :id="'date-'.$suffix" label="Harvest date" type="date" :min="$cycle->started_on" :value="$harvest?->harvest_date->toDateString()" required />
    <x-admin.project-field name="quantity" :id="'quantity-'.$suffix" label="Harvest weight (kg)" type="number" min="0.01" step="0.01" :value="$harvest?->quantity" required />
    <x-admin.project-field name="remarks" :id="'remarks-'.$suffix" label="Remarks" type="textarea" maxlength="4000" :value="$harvest?->remarks" />
    <button class="workspace-button">Save harvest</button>
</form>
