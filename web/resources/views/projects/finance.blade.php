@php
    use App\Models\FinanceEntryType;
    use App\Models\ProjectFundingSource;
    use App\Services\Project\FinanceWorkspace;

    $finance = $finance ?? $records;
    $financeCycle = $financeCycle ?? null;
    $type = $finance['type'];
    $rows = $finance['rows'];
    $entry = $finance['entry'];
    $choices = $finance['choices'];
    $pending = $finance['pending'];
    $today = now('Asia/Manila')->toDateString();
    $productionContext = request()->only(FinanceWorkspace::PRODUCTION_CONTEXT);
    $projectFinanceParams = ['project' => $project, 'tab' => 'finance'] + $productionContext;
    $financeParams = $financeCycle
        ? ['project' => $project, 'tab' => 'production', 'cycle' => $financeCycle->id, 'cycle_finance' => 1] + $productionContext
        : $projectFinanceParams + ($pending ? ['finance_view' => 'pending'] : []) + request()->only('finance_cycle');
    $currentList = $financeParams + ['finance_type' => $type->value] + request()->only('finance_page');
    $listUrl = route($showRoute, $currentList);
    $returnCycle = request()->query('finance_cycle');
    $cycleReturn = is_string($returnCycle) && Str::isUuid($returnCycle);
    $harvestScope = $cycleReturn && isset($productionContext['selected_harvest'])
        ? ['cycle' => $returnCycle] : ['production_view' => 'harvests'];
    $harvestLink = route($showRoute, ['project' => $project, 'tab' => 'production'] + $harvestScope + $productionContext + request()->only(['finance_type', 'finance_page']));
    $money = static fn ($value) => $value === null ? '—' : '₱'.preg_replace('/\B(?=(\d{3})+\.)/', ',', (string) $value);
    $kg = static function ($value) {
        [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');
        $fraction = rtrim($fraction, '0');

        return preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole).($fraction === '' ? '' : '.'.$fraction).' kg';
    };
    $date = static fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('M j, Y') : '—';
    $dateField = match($type) {
        FinanceEntryType::Sales => 'sale_date',
        FinanceEntryType::Uses => 'used_on',
        FinanceEntryType::Expenses => 'incurred_on',
        FinanceEntryType::Investments => 'planned_on',
    };
    $recordTitle = static fn ($record) => match($type) {
        FinanceEntryType::Sales => 'Harvest sale',
        FinanceEntryType::Uses => Str::headline($record->purpose->value),
        FinanceEntryType::Expenses => Str::headline($record->category),
        FinanceEntryType::Investments => $record->source ?? 'Linked expense',
    };
    $recordCycle = static fn ($record) => in_array($type, [FinanceEntryType::Sales, FinanceEntryType::Uses], true) ? $record->harvest?->cycle : $record->cycle;
    $scope = static fn ($cycle) => $cycle ? implode(' · ', array_filter([$cycle->unit?->site?->name, $cycle->unit?->label, 'Cycle '.$cycle->cycle_number])) : 'Project-wide';
    $statusBadge = static function ($record) use ($type) {
        if ($type === FinanceEntryType::Investments) {
            return $record->cycle_id === null ? ['planned', 'Planned'] : ['utilized', 'Utilized'];
        }

        return [$record->status->value, $record->acceptance_method?->label() ?? Str::headline($record->status->value)];
    };
    $change = $finance['change'];
    $person = static fn ($user) => $user ? trim($user->first_name.' '.$user->last_name) : '—';
@endphp
@vite('resources/js/project-finance.js')

<section class="project-inventory project-production project-finance" data-finance-workspace>
    <noscript><p class="workspace-notice">Enable JavaScript to open transaction details.</p></noscript>
    @unless ($financeCycle)
        <header class="inventory-heading">
            <div>
                <h2>{{ $pending ? 'Review pending' : 'Financial Records' }}</h2>
                <p>{{ $project->project_name }} · {{ $project->association->name }}</p>
            </div>
            <div class="production-actions">
                @if ($pending)
                    <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, $projectFinanceParams + request()->only('finance_cycle')) }}">Back to project transactions</a>
                @elseif ($finance['reviewer'])
                    <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, $financeParams + ['finance_view' => 'pending']) }}">Review pending</a>
                @endif
                @if ($choices['canExpense'] ?? false)
                    <button class="workspace-button workspace-button-secondary" type="button" data-finance-open="expense">Record expense</button>
                @endif
                @if ($choices['canInvest'] ?? false)
                    <button class="workspace-button" type="button" data-finance-open="investment">Plan investment</button>
                @endif
            </div>
        </header>
        @unless ($pending)
            <div class="inventory-notice inventory-info inventory-heading">
                <p>
                    @if ($finance['canWrite'] && $project->workflow_status !== \App\Models\ProjectStatus::Completed)
                        Record harvest sales and uses from the selected harvest.
                    @else
                        You have read-only access to these financial records.
                    @endif
                </p>
                <div class="inventory-actions">
                    <a class="workspace-button workspace-button-secondary" href="{{ $harvestLink }}">Go to Harvest History</a>
                    @if ($cycleReturn)
                        <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, ['project' => $project, 'tab' => 'production', 'cycle' => $returnCycle, 'cycle_finance' => 1] + $productionContext) }}">Back to cycle financial summary</a>
                    @endif
                </div>
            </div>
        @endunless
    @endunless
    @if ($financeCycle)
        @include('projects.finance-summary', ['summary' => $finance['summary']])
    @endif
    <section class="inventory-panel" aria-labelledby="finance-list-title">
        <header>
            <h3 id="finance-list-title">{{ $financeCycle ? 'Cycle '.$financeCycle->cycle_number.' records' : ($pending ? 'Entries eligible for your review' : 'Project transactions') }}</h3>
            <p>{{ $financeCycle ? $scope($financeCycle) : ($pending ? 'Review each entry independently.' : 'Records across this project’s production units and cycles.') }}</p>
            <nav class="workspace-tabs" aria-label="Financial record types">
                @foreach ($finance['types'] as $option)
                    <a href="{{ route($showRoute, $financeParams + ['finance_type' => $option->value]) }}" @if ($type === $option) aria-current="page" @endif>{{ $option->name }}</a>
                @endforeach
            </nav>
        </header>
        @if ($rows->isEmpty())
            <p class="inventory-empty">{{ $pending ? 'No entries are eligible for your review.' : 'No '.strtolower($type->name).' on this page.' }}</p>
        @else
            <table class="inventory-table" aria-labelledby="finance-list-title">
                <thead><tr>
                    @foreach (['Date', 'Record and scope', 'Quantity or amount', 'Status', 'Action'] as $label)
                        <th scope="col">{{ $label }}</th>
                    @endforeach
                </tr></thead>
                <tbody>
                    @foreach ($rows as $record)
                        @php
                            $scopeCycle = $recordCycle($record);
                            [$status, $statusLabel] = $statusBadge($record);
                            $visibleGross = $scopeCycle?->funding_source === ProjectFundingSource::Association;
                            $value = match($type) {
                                FinanceEntryType::Sales => $kg($record->quantity_sold).($visibleGross ? ' · '.$money($record->gross_revenue) : ''),
                                FinanceEntryType::Uses => $kg($record->quantity_used),
                                FinanceEntryType::Expenses => $money($record->amount),
                                FinanceEntryType::Investments => $record->expense_id ? 'Linked expense' : $money($record->amount),
                            };
                        @endphp
                        <tr>
                            <td><span class="inventory-mobile-label">Date</span>{{ $date($record->$dateField) }}</td>
                            <th scope="row">
                                {{ $recordTitle($record) }}<small>{{ $scope($scopeCycle) }}</small>
                                @if ($pending)<small>Submitted by {{ $person($record->recordedBy) }}</small>@endif
                            </th>
                            <td><span class="inventory-mobile-label">Quantity or amount</span><strong>{{ $value }}</strong></td>
                            <td><span class="inventory-mobile-label">Status</span><span class="inventory-badge" data-status="{{ $status }}">{{ $statusLabel }}</span></td>
                            <td><div class="inventory-actions"><a class="workspace-button workspace-button-secondary" data-finance-entry="{{ $record->id }}" href="{{ route($showRoute, $currentList + ['finance_entry' => $record->id]) }}">{{ $pending ? 'Review entry' : 'View details' }}</a></div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @if ($rows->total())
            <p class="inventory-table-footer">Showing {{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }} of {{ $rows->total() }} records</p>
        @endif
        <x-admin.record-pagination :records="$rows" label="Financial records pages" />
    </section>

    <p class="inventory-notice inventory-warning" data-finance-pending hidden>
        A submission is awaiting confirmation.
        <button class="workspace-button workspace-button-secondary" type="button" data-finance-resume>Review and retry</button>
    </p>
    @include('projects.finance-drawer', ['detailOpen' => $entry !== null])
    @if ($entry)
        @include('projects.finance-entry')
    @endif
    @foreach (['expense' => 'canExpense', 'investment' => 'canInvest'] as $mode => $permission)
        @if ($choices[$permission] ?? false)
            @include('projects.finance-form', ['mode' => $mode, 'record' => null])
        @endif
    @endforeach
</section>
