@php
    $applied = [];
    foreach ($options as $field => $items) {
        if (isset($filters[$field])) {
            $applied[] = $items[$filters[$field]];
        }
    }
    if (isset($filters['status'])) {
        $applied[] = $filters['status'];
    }
    $range = match (true) {
        isset($filters['from'], $filters['to']) => $filters['from'].' to '.$filters['to'],
        isset($filters['from']) => 'From '.$filters['from'],
        isset($filters['to']) => 'Through '.$filters['to'],
        default => 'All dates',
    };
@endphp

@if ($tab === 'reports')
    <form action="{{ $index }}" method="get" class="rp-choice">
        @foreach (Arr::except($base, 'report') as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <label for="report-type">Report</label>
        <select name="report" id="report-type">
            @foreach ($types as $value => $label)
                <option value="{{ $value }}" @selected($filters['report'] === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="workspace-button" type="submit">View report</button>
    </form>
@endif

<details class="rp-filters" @if ($errors->any() || isset($limitMessage)) open @endif>
    <summary>
        <span class="rp-filter-label"><x-icon name="filter" width="18" height="18" /> Filters</span>
        <span class="rp-current">{{ implode(' · ', [$range, ucfirst($filters['period']), ...$applied]) }}</span>
        <x-icon name="chevron-down" width="17" height="17" />
    </summary>
    <form data-report-filters class="rp-filterbar" action="{{ $index }}" method="get">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="hidden" name="report" value="{{ $filters['report'] }}">
        @foreach ($options as $field => $items)
            <label>{{ ucfirst($field) }}
                <select name="{{ $field }}">
                    <option value="">All</option>
                    @foreach ($items as $value => $label)
                        <option value="{{ $value }}" @selected((string) ($filters[$field] ?? '') === (string) $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        <label>Current status
            <select name="status">
                <option value="">All</option>
                @foreach (\App\Models\ProjectStatus::cases() as $state)
                    <option @selected(($filters['status'] ?? null) === $state->value)>{{ $state->value }}</option>
                @endforeach
            </select>
        </label>
        @foreach (['from', 'to'] as $date)
            <label>{{ ucfirst($date) }}
                <input type="date" name="{{ $date }}" value="{{ $filters[$date] ?? '' }}">
            </label>
        @endforeach
        <label>Group by
            <select name="period">
                @foreach (['monthly', 'quarterly', 'yearly'] as $period)
                    <option value="{{ $period }}" @selected($filters['period'] === $period)>{{ ucfirst($period) }}</option>
                @endforeach
            </select>
        </label>
        <div class="rp-actions">
            <button type="submit" class="workspace-button">Apply filters</button>
            <a href="{{ $reset }}">Reset filters</a>
        </div>
    </form>
</details>
