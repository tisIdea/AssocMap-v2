@if ($records['harvestHistory'] === null)
    <p class="workspace-notice">Individual harvest records require harvest-history access. Cycle totals and performance are available in Cycle Details.</p>
@else
    @php($list = $records['harvestHistory'])
    <div data-harvest-workspace class="inventory-content">
        <form method="GET" action="{{ route($showRoute, $project) }}" class="inventory-filters production-filters production-harvest-filters">
            <input type="hidden" name="tab" value="production">
            <input type="hidden" name="production_view" value="harvests">
            <label>Search unit or site<input name="unit_search" type="search" value="{{ $records['filters']['search'] }}" maxlength="100"></label>
            <label>Harvest type<select name="harvest_kind">
                <option value="">All types</option>
                @foreach (['partial' => 'Partial', 'final' => 'Final'] as $kind => $label)
                    <option value="{{ $kind }}" @selected($records['harvestFilters']['kind'] === $kind)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>From date<input name="harvest_from" type="date" value="{{ $records['harvestFilters']['from'] }}"></label>
            <label>To date<input name="harvest_to" type="date" value="{{ $records['harvestFilters']['to'] }}"></label>
            <div class="production-actions">
                <button type="submit" class="workspace-button workspace-button-secondary">Apply filters</button>
                @if ($records['filters']['search'] || array_filter($records['harvestFilters']))
                    <a class="workspace-button workspace-button-secondary" href="{{ $productionUrl }}">Clear</a>
                @endif
            </div>
        </form>
        <section class="inventory-panel" aria-labelledby="project-harvest-history">
            <header><h3 id="project-harvest-history">Harvest History</h3></header>
            @if ($list->isEmpty())
                <p class="inventory-empty">No harvest transactions match this view.</p>
            @else
                <table class="inventory-table" aria-labelledby="project-harvest-history">
                    <thead><tr>
                        @foreach (['Harvest Date', 'Production Unit and Site', 'Cycle', 'Harvest Type', 'Quantity', 'Current Cycle Status', 'Actions'] as $column)
                            <th scope="col">{{ $column }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($list as $entry)
                            @php($item = $entry->cycle)
                            <tr>
                                <th scope="row">{{ $entry->harvest_date->format('M j, Y') }}</th>
                                <td><span class="inventory-mobile-label">Production Unit and Site</span>{{ $item->unit?->label ?? 'Unit unavailable' }}<small>{{ $item->unit?->site?->name }}</small></td>
                                <td><span class="inventory-mobile-label">Cycle</span>{{ $item->cycle_number }}</td>
                                <td><span class="inventory-mobile-label">Harvest Type</span><span class="inventory-badge" data-status="{{ $entry->kind->value }}">{{ Str::headline($entry->kind->value) }}</span></td>
                                <td><span class="inventory-mobile-label">Quantity</span>{{ $formatKg($entry->quantity) }}
                                    @if ($entry->weight_basis)<small>{{ Str::headline($entry->weight_basis->value) }}</small>@endif
                                </td>
                                <td><span class="inventory-mobile-label">Current Cycle Status</span><span class="inventory-badge" data-status="{{ $item->status->value }}">{{ Str::headline($item->status->value) }}</span>
                                    @if ($entry->kind === \App\Models\ProjectHarvestKind::Final && $entry->quantity === '0.000' && $entry->loss_issue_id)
                                        <small>{{ $item->status === \App\Models\ProductionCycleStatus::Lost ? 'Total production loss' : 'Previous harvest preserved' }}</small>
                                    @endif
                                </td>
                                <td><div class="inventory-actions">
                                    <button type="button" class="workspace-button workspace-button-secondary" data-project-harvest="{{ $entry->id }}"
                                        aria-label="View Harvest Details for {{ $item->unit?->label }}, {{ $entry->harvest_date->format('M j, Y') }}, {{ $formatKg($entry->quantity) }}"
                                        data-cycle="{{ $item->id }}" data-cycle-number="{{ $item->cycle_number }}" data-unit="{{ $item->unit?->label }}"
                                        data-started="{{ $item->started_on->toDateString() }}" disabled>View Harvest Details</button>
                                    <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, ['project' => $project, 'tab' => 'production', 'cycle' => $item->id] + $productionContext) }}">View Cycle</a>
                                </div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
            @if ($list->hasPages() || $list->currentPage() > 1)
                <div class="inventory-table-footer"><x-admin.record-pagination :records="$list" label="Harvest History" /></div>
            @endif
        </section>
        @include('projects.harvest-detail-drawer')
    </div>
    @foreach ($harvestCommands as $mode => $label)
        @include('projects.harvest-editor')
    @endforeach
@endif
