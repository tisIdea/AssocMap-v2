@php
    $cycle = $records['cycle'] ?? null;
    $section = $records['section'];
    $productionContext = ['production_view' => $section] + request()->only(['unit_search', 'cycle_status', 'funding', 'growing_page', 'history_page', 'page', 'harvest_kind', 'harvest_from', 'harvest_to']);
    $cycleFinance = $records['finance'] ?? null;
    $canCycleFinance = $cycle && isset($tabs['finance']) && $cycle->status !== \App\Models\ProductionCycleStatus::Voided;
    $financeWrites = isset($tabs['finance']) && auth('web')->user()->can('recordFinance', $project)
        && ! \App\Http\Middleware\DevelopmentPreview::enabled(request());
    $productionUrl = route($showRoute, ['project' => $project, 'tab' => 'production'] + ($cycle ? $productionContext : ['production_view' => $section]));
    $cycleParams = ['project' => $project, 'tab' => 'production', 'cycle' => $cycle?->id] + $productionContext;
    $harvest = $records['harvest'] ?? null;
    $harvestView = $harvest['view'] ?? 'summary';
    $showHarvest = $cycle && $harvest;
    $projectHarvests = ! $cycle && $section === 'harvests' && $records['canHistory'];
    $formatKg = function ($quantity) {
        $parts = explode('.', (string) ($quantity ?? '0'), 2);
        $fraction = rtrim($parts[1] ?? '', '0');
        return preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $parts[0]).($fraction === '' ? '' : '.'.$fraction).' kg';
    };
    $dateLabel = fn ($value) => $value ? Illuminate\Support\Carbon::parse($value)->format('M j, Y') : 'Unavailable';
    $today = now('Asia/Manila')->toDateString();
    $fundingLabels = ['saad' => 'SAAD', 'association' => 'Association-funded'];
    $countUnit = mb_strtolower($project->commodity?->name ?? '') === 'seaweed' ? 'planting points' : 'fingerlings';
    $seaweed = $countUnit === 'planting points';
    $commands = array_filter([
        'dimensions' => !empty($records['dimensionMethods']) ? 'Verify Historical Dimensions' : null,
        'defaults' => ! $cycle && $section === 'active' && $records['defaults'] ? 'Production Defaults' : null,
        'register' => ! $cycle && $section === 'active' && $records['register'] ? 'Register Existing Cycle' : null,
        'stock' => ! $cycle && $section === 'active' && $records['stock'] ? '+ Start New Cycle' : null,
        'adjust' => ($records['adjust'] ?? false) ? 'Adjust Forecast' : null,
        'correct' => ($records['correct'] ?? false) ? 'Correct Stocking' : null,
        'void' => ($records['void'] ?? false) ? 'Void Stocking' : null,
    ]);
    $harvestCommands = $showHarvest ? array_filter([
        'harvest' => $harvest['record'] ? 'Record Harvest' : null,
        ...$harvest['lossActions'],
        'harvest-correct' => $harvest['correct'] && $harvest['history'] ? 'Correct Harvest' : null,
    ]) : ($projectHarvests && $records['admin'] ? ['harvest-correct' => 'Correct Harvest'] : []);
    $startOptions = $records['startOptions'] ?? [];
    $configuration = [
        'overview' => $productionUrl,
        'today' => $today,
        'funding' => $fundingLabels,
        'stockable' => $startOptions ? route('projects.production.stockable-inputs', $project, false) : null,
        'preview' => $startOptions ? route('projects.production.preview', $project, false) : null,
        'seaweed' => $seaweed,
        'ready' => $startOptions ? route('projects.production.ready-units', $project, false) : null,
        'defaults' => isset($commands['defaults']) ? route('projects.production.defaults', $project, false) : null,
        'monitor' => $cycle && $records['monitor'] ? route('projects.production.cycles.monitoring', [$project, $cycle], false) : null,
        'investments' => $startOptions['investments'] ?? [],
        'restockedUnits' => $startOptions['restockedUnits'] ?? [],
    ];
    if ($projectHarvests) {
        $harvest = ['admin' => $records['admin']];
        $configuration['harvest'] = [
            'mode' => 'project',
            'detail' => route('projects.production.cycles.harvests.show', [$project, 'CYCLE_ID', 'HARVEST_ID'], false).'?workspace=1',
        ];
    }
    if ($cycle) {
        if ($showHarvest) {
            $configuration['harvest'] = [
                'mode' => $harvestView,
                'currentForecastKg' => $records['current']['expected_kg'],
                'showPerformance' => $cycle->status !== \App\Models\ProductionCycleStatus::Growing || $harvestView === 'performance',
                'openRecord' => request()->boolean('record_harvest') && isset($harvestCommands['harvest']),
                'performance' => route('projects.production.cycles.performance', [$project, $cycle], false).'?workspace=1',
                'history' => $harvest['history'] ? route('projects.production.cycles.harvests', [$project, $cycle], false) : null,
                'detail' => $harvest['history'] ? route('projects.production.cycles.harvests.show', [$project, $cycle, 'HARVEST_ID'], false).'?workspace=1' : null,
                'started' => $cycle->started_on->toDateString(),
                'unit' => $cycle->unit?->label,
                'cycle' => $cycle->cycle_number,
                'cycleId' => $cycle->id,
            ];
        }
        $countUnit = mb_strtolower($cycle->commodity?->name ?? $project->commodity?->name ?? '') === 'seaweed' ? 'planting points' : 'fingerlings';
        $survival = $cycle->adjusted_survival_fraction ?? $cycle->survival_fraction;
        $weight = $cycle->adjusted_expected_kg_each ?? $cycle->expected_kg_each;
        $duration = $cycle->adjusted_culture_duration_days ?? $cycle->culture_duration_days;
        $percent = fn ($value) => $value === null ? 'Unavailable' : rtrim(rtrim(number_format($value * 100, 4, '.', ''), '0'), '.').'%';
        $kgLabel = fn ($value) => $value === null ? 'Unavailable' : rtrim(rtrim(number_format($value, 6, '.', ','), '0'), '.').' kg';
        $facts = [
            'Project' => $project->project_name, 'Association' => $project->association->name,
            'Production site' => $cycle->unit?->site?->name, 'Production unit' => $cycle->unit?->label,
            'Cycle' => $cycle->cycle_number, 'Commodity' => $cycle->commodity?->name, 'Production system' => $cycle->production_system,
            'Funding source' => $fundingLabels[$cycle->funding_source?->value] ?? null,
            'Unit Dimensions' => $records['dimensions'],
            ($seaweed ? 'Planting Density' : 'Stocking Density') => $records['density'],
            ($seaweed ? 'Actual Planting Date' : 'Actual stocking date') => $dateLabel($cycle->started_on),
            'Stocked quantity' => $cycle->stocked_count === null ? null : number_format($cycle->stocked_count).' '.$countUnit,
            'Registration' => $cycle->registered_existing ? 'Registered Existing' : 'Stocking allocation',
            'Status' => Str::headline($cycle->status->value),
        ];
        $forecast = [
            'Expected survival' => $percent($survival), 'Expected average weight' => $kgLabel($weight),
            'Culture duration' => $duration ? $duration.' days' : 'Unavailable',
            'Expected harvest quantity' => $kgLabel($records['current']['expected_kg']),
            'Expected harvest date' => $dateLabel($records['current']['expected_harvest_on']),
        ];
    }
    if ($cycleFinance) {
        $configuration['harvest'] = null;
    }
    if (isset($configuration['harvest']) && isset($tabs['finance'])) {
        $configuration['harvest']['financeUrl'] = route($showRoute, ['project' => $project, 'tab' => 'finance'] + $productionContext + request()->only(['finance_type', 'finance_page', 'harvest_view', 'harvest_page']), false);
    }
@endphp

@vite('resources/js/project-production.js')

<section class="project-inventory project-production" data-production="{{ json_encode($configuration, JSON_THROW_ON_ERROR) }}">
    @if ($cycle)
        <a class="workspace-button workspace-button-secondary justify-self-start" href="{{ $productionUrl }}">Back to Production</a>
    @endif
    <header class="inventory-heading">
        <div>
            <h2>{{ $cycle ? ($cycle->unit?->label ?? 'Production unit unavailable').' · Cycle '.$cycle->cycle_number : 'Production' }}</h2>
            @if ($cycle)
                <p><span class="inventory-badge" data-status="{{ $cycle->status->value }}">{{ Str::headline($cycle->status->value) }}</span>
                    @if ($cycle->registered_existing)<span class="inventory-badge">Registered Existing</span>@endif
                </p>
            @else
                <p>View stocking, growing cycles and harvests across production units.</p>
            @endif
        </div>
        <div class="production-actions">
            @if ($canCycleFinance)
                <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, $cycleParams + ($cycleFinance ? request()->only('harvest_view') : ['cycle_finance' => 1] + request()->only('harvest_view'))) }}">
                    {{ $cycleFinance ? 'Back to cycle details' : 'Cycle Financial Summary' }}
                </a>
            @endif
            @if ($cycle && ! $cycleFinance && $records['monitor'])
                <a class="workspace-button workspace-button-secondary" href="#production-monitoring">View Monitoring</a>
            @endif
            @if (! $cycle)
            @foreach ($commands as $mode => $label)
                <button type="button" class="workspace-button {{ $mode === 'stock' ? '' : 'workspace-button-secondary' }}"
                    data-production-open="{{ $mode }}" disabled>{{ $label }}</button>
            @endforeach
            @endif
        </div>
    </header>

    <p class="inventory-notice inventory-warning" data-production-pending hidden>
        A submission is awaiting confirmation.
        <button type="button" class="workspace-button workspace-button-secondary" data-production-resume>Review and retry</button>
    </p>
    @if ($cycleFinance)
        @include('projects.finance', ['finance' => $cycleFinance, 'financeCycle' => $cycle])
    @elseif ($cycle)
        @include('projects.production-detail')
        @if ($showHarvest)
            @include('projects.harvest-workspace')
        @endif
        @if ($commands !== [])
            <section class="inventory-panel" aria-labelledby="production-admin-actions">
                <header><h3 id="production-admin-actions">Administrative Actions</h3></header>
                <div class="production-facts production-actions">
                    @foreach ($commands as $mode => $label)
                        <button type="button" class="workspace-button workspace-button-secondary" data-production-open="{{ $mode }}" disabled>{{ $label }}</button>
                    @endforeach
                </div>
            </section>
        @endif
    @else
        <dl class="inventory-metrics" aria-label="Project production totals">
            @foreach ($records['summary'] as $label => $number)
                @if ($number !== null)
                    <div><dt>{{ $label }}</dt><dd>{{ number_format($number) }}</dd></div>
                @endif
            @endforeach
            <div><dt>Total Harvested (kg)</dt>
                @forelse ($records['totals'] as $basis => $total)
                    <dd>{{ $formatKg($total) }}{{ $basis ? ' · '.ucfirst($basis) : '' }}</dd>
                @empty
                    <dd>{{ $formatKg(0) }}</dd>
                @endforelse
            </div>
        </dl>
        <nav class="workspace-tabs" aria-label="Production views">
            @foreach (['active' => 'Active Cycles', 'harvests' => 'Harvest History', 'cycles' => 'Cycle History'] as $view => $label)
                <a href="{{ route($showRoute, ['project' => $project, 'tab' => 'production', 'production_view' => $view] + $productionContext) }}"
                    @if ($section === $view) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        @if ($section === 'harvests')
            @include('projects.production-harvest-history')
        @else
        @if (($records['readyCount'] ?? null) !== null)
            <p>Available Ready units for stocking: {{ number_format($records['readyCount']) }}</p>
        @endif
        <form method="GET" action="{{ route($showRoute, $project) }}" class="inventory-filters production-filters">
            <input type="hidden" name="tab" value="production">
            <input type="hidden" name="production_view" value="{{ $section }}">
            <label>Search unit or site<input name="unit_search" type="search" value="{{ $records['filters']['search'] }}" maxlength="100"></label>
            @if ($section === 'cycles')
            <label>Status<select name="cycle_status">
                <option value="">All statuses</option>
                @foreach ($records['cycleStatuses'] as $status)
                    <option value="{{ $status->value }}" @selected($records['filters']['group'] === $status->value)>{{ Str::headline($status->value) }}</option>
                @endforeach
            </select></label>
            @endif
            <label>Funding<select name="funding">
                <option value="">All funding</option>
                @foreach ($fundingLabels as $funding => $label)
                    <option value="{{ $funding }}" @selected($records['filters']['funding'] === $funding)>{{ $label }}</option>
                @endforeach
            </select></label>
            <div class="admin-record-actions text-sm">
                <button type="submit" class="workspace-button">Apply filters</button>
                @if (array_filter($records['filters']))
                    <a class="workspace-button workspace-button-secondary" href="{{ $productionUrl }}">Clear</a>
                @endif
            </div>
        </form>
        @include('projects.production-list')
        @endif
    @endif

    @if (! $cycleFinance && ($commands !== [] || $harvestCommands !== []))
        <noscript><p class="workspace-notice">Enable JavaScript to record or update production.</p></noscript>
        @foreach ($commands as $mode => $label)
            @include('projects.production-editor')
        @endforeach
        <dialog class="inventory-dialog production-modal" aria-labelledby="production-saved-title" data-production-success>
            <header class="inventory-dialog-header"><h2 id="production-saved-title">Production updated</h2></header>
            <div class="inventory-dialog-body"><p class="inventory-notice inventory-success" data-success-message></p></div>
            <footer class="inventory-dialog-footer">
                <a class="workspace-button workspace-button-secondary" data-success-return href="{{ $productionUrl }}">Return to Production</a>
                <a class="workspace-button" data-success-detail hidden>View Cycle Details</a>
            </footer>
        </dialog>
    @endif
</section>
