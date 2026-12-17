@extends(match ($role) {
    'system_admin' => 'layouts.admin',
    'field_officer' => 'layouts.field-officer',
    default => 'layouts.member',
})
@section('title', 'Production monitoring')
@section('content')
    <p><a href="{{ match ($role) {
        'system_admin' => route('admin.projects.show', $project),
        'field_officer' => route('field-officer.projects.show', $project),
        default => route('member.associations.show', $project->association_id),
    } }}">Back to workspace</a></p>
    <h1>Production monitoring</h1>
    <p>{{ $project->project_name }}</p>
    <x-admin.feedback />
    @if ($canStock)
        <section class="workspace-card admin-record-panel">
            <h2>Record actual stocking</h2>
            @if ($stockingReceipts->isEmpty())
                <p>No confirmed live inputs with pending stocking at a Ready site.</p>
            @else
                <form class="admin-project-form" method="POST" action="{{ route('projects.production.stocking', $project) }}">
                    @csrf
                    <input name="stocking_key" type="hidden" value="{{ old('stocking_key', (string) Illuminate\Support\Str::uuid()) }}">
                    <x-admin.project-field name="delivery_id" label="Confirmed live input" type="select" required>
                        <option value="">Select a receipt item</option>
                        @foreach ($stockingReceipts as $receipt)
                            <option value="{{ $receipt->id }}" @selected(old('delivery_id') == $receipt->id)>
                                {{ $receipt->item }} · {{ $receipt->site_name }} · received {{ $receipt->delivered_on }} · {{ $receipt->remaining }} {{ $receipt->unit }} available
                            </option>
                        @endforeach
                    </x-admin.project-field>
                    <x-admin.project-field name="stocked_on" label="Actual stocking date" type="date" :max="now('Asia/Manila')->toDateString()" required />
                    <x-admin.project-field name="quantity" label="Quantity stocked (in receipt units)" type="number" min="0.01" step="0.01" required />
                    <x-admin.project-field name="cycle_selection" label="Production cycle" type="select" required>
                        <option value="new">Start a new cycle</option>
                        @foreach ($stockingCycles as $cycle)
                            <option value="{{ $cycle->id }}" @selected(old('cycle_selection') == $cycle->id)>Cycle {{ $cycle->id }} · {{ $cycle->started_on }}</option>
                        @endforeach
                    </x-admin.project-field>
                    <button class="workspace-button">Save stocking</button>
                </form>
            @endif
            @if ($recentStocking->isNotEmpty() || $recentStocking->hasPages())
                <h3>Stocking records</h3>
                <ul>
                    @foreach ($recentStocking as $stock)
                        <li>{{ $stock->stocked_on }} · {{ $stock->item }} · {{ $stock->quantity }} {{ $stock->unit }} · Cycle {{ $stock->cycle_id }}</li>
                    @endforeach
                </ul>
                <x-admin.record-pagination :records="$recentStocking" label="Stocking records" />
            @endif
        </section>
    @endif
    @if ($canReadHarvest)
    @forelse ($cycles as $cycle)
        <section class="workspace-card admin-record-panel">
            <h2>Cycle {{ $cycle->id }} &middot; {{ $cycle->started_on }}</h2>
            <p>{{ $cycle->window_starts_on ? $cycle->window_starts_on.' to '.$cycle->window_ends_on : 'Harvest window not set' }}</p>
            @if ($cycle->harvest_status)<p>{{ $cycle->harvest_status }}</p>@endif
            <dl class="admin-record-facts">
                <div><dt>Harvest target</dt><dd>{{ $cycle->target_display }}</dd></div>
                @if ($cycle->stocked->isNotEmpty())
                    <div><dt>Stocking quantity</dt><dd>{{ $cycle->stocked->map(fn ($batch) => $batch['quantity'].' '.$batch['unit'])->implode(', ') }}</dd></div>
                @endif
                <div><dt>Harvested</dt><dd>{{ $cycle->totals['quantity'] }} kg</dd></div>
                <div><dt>Sold</dt><dd>{{ $cycle->totals['sold_kg'] }} kg</dd></div>
                <div><dt>Consumed or used</dt><dd>{{ $cycle->totals['used_kg'] }} kg</dd></div>
                <div><dt>Remaining stock</dt><dd>{{ $cycle->remaining_kg }} kg</dd></div>
                <div><dt>Gross sales</dt><dd>PHP {{ $cycle->totals['gross_sales'] }}</dd></div>
            </dl>

            @if ($project->acceptsMonitoring() && $role !== 'system_admin')
                <details class="my-4">
                    <summary>Edit harvest target and window</summary>
                    <form method="POST" action="{{ route('projects.production.target', [$project, $cycle->id]) }}" class="admin-project-form">
                        @csrf
                        @method('PUT')
                        <x-admin.project-field name="target_kg" :id="'target-'.$cycle->id" label="Harvest target (kg)" type="number" min="0.01" step="0.01" :value="$cycle->target_kg" required />
                        <x-admin.project-field name="window_starts_on" :id="'window-start-'.$cycle->id" label="Harvest window start" type="date" :min="$cycle->started_on" :value="$cycle->window_starts_on" />
                        <x-admin.project-field name="window_ends_on" :id="'window-end-'.$cycle->id" label="Harvest window end" type="date" :min="$cycle->started_on" :value="$cycle->window_ends_on" />
                        <button class="workspace-button">Save target</button>
                    </form>
                </details>
            @endif
            @if ($project->acceptsMonitoring())
                <details class="my-4">
                    <summary>Record a harvest</summary>
                    @include('projects.harvest-form', ['harvest' => null])
                </details>
            @endif
            @forelse ($cycle->harvests as $harvest)
                <article class="mt-4 border-t border-slate-200 pt-4">
                    <h3>{{ $harvest->harvest_date->toDateString() }} &middot; {{ $harvest->quantity }} kg @if ($harvest->timing) &middot; {{ $harvest->timing }} @endif</h3>
                    <p>Remaining stock {{ $harvest->remaining_kg }} kg</p>
                    @if ($harvest->remarks)<p>{{ $harvest->remarks }}</p>@endif
                    @if ($project->acceptsMonitoring())
                        <details class="my-3">
                            <summary>Edit harvest</summary>
                            @include('projects.harvest-form')
                        </details>
                    @endif

                    @foreach (['sales' => 'Sale', 'uses' => 'Stock use'] as $kind => $label)
                        <section class="my-4">
                            <h4>{{ $kind === 'sales' ? 'Sales' : 'Consumption and other uses' }}</h4>
                            @foreach ($harvest->{$kind} as $distribution)
                                @if ($kind === 'sales')
                                    <p>{{ $distribution->sale_date->toDateString() }} &middot; {{ $distribution->quantity_sold }} kg at PHP {{ $distribution->unit_price }} per kg</p>
                                @else
                                    <p>{{ $distribution->used_on->toDateString() }} &middot; {{ $distribution->quantity_used }} kg &middot; {{ $distribution->purpose }}</p>
                                @endif
                                @if ($project->acceptsMonitoring())
                                    <details class="my-2">
                                        <summary>Edit {{ strtolower($label) }}</summary>
                                        @include('projects.distribution-form')
                                    </details>
                                @endif
                            @endforeach
                            @if ($project->acceptsMonitoring())
                                <details class="my-2">
                                    <summary>Record {{ strtolower($label) }}</summary>
                                    @include('projects.distribution-form', ['distribution' => null])
                                </details>
                            @endif
                        </section>
                    @endforeach
                </article>
            @empty
                <p>No harvests recorded.</p>
            @endforelse
        </section>
    @empty
        <p>No production cycles. Record actual stocking to start a cycle.</p>
    @endforelse
    <x-admin.record-pagination :records="$cycles" label="Production cycle pages" />
    @endif
@endsection
