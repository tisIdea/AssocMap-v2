@if ($tab === 'reports')
    <form action="{{ $index }}" method="get" class="rp-choice" data-rp-submit>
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
<form data-report-filters data-rp-submit class="rp-filterbar" action="{{ $index }}" method="get">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <input type="hidden" name="report" value="{{ $filters['report'] }}">
    @if (isset($filters['q']))
        <input type="hidden" name="q" value="{{ $filters['q'] }}">
    @endif
    @foreach (['association', 'project'] as $field)
        <div class="rp-picker">
            <label for="rp-{{ $field }}">{{ ucfirst($field) }}</label>
            <select name="{{ $field }}" id="rp-{{ $field }}">
                <option value="">All {{ $field }}s</option>
                @foreach ($options[$field] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters[$field] ?? '') === $value)>{{ $field === 'project' && str_contains($label, ' - ') ? Str::after($label, ' - ').' · '.Str::before($label, ' - ') : $label }}</option>
                @endforeach
            </select>
            @if ($options[$field]->count() > 1)
                <button type="button" hidden data-find aria-label="Search {{ $field }}s" aria-haspopup="dialog">
                    <x-icon name="search" width="17" height="17" />
                </button>
            @endif
        </div>
    @endforeach
    <label>Group by
        <select name="period">
            @foreach (['monthly', 'quarterly', 'yearly'] as $period)
                <option value="{{ $period }}" @selected($filters['period'] === $period)>{{ ucfirst($period) }}</option>
            @endforeach
        </select>
    </label>
    <details class="rp-filters" @if ($errors->any() || isset($limitMessage)) open @endif>
        <summary><x-icon name="filter" width="17" height="17" /> Filters
            @if ($secondary)
                <span class="rp-count">{{ count($secondary) }}</span>
            @endif
        </summary>
        <div class="rp-secondary">
            @foreach (['from', 'to'] as $date)
                <label>{{ ucfirst($date) }}
                    <input type="date" name="{{ $date }}" value="{{ $filters[$date] ?? '' }}">
                </label>
            @endforeach
            @foreach (['municipality', 'commodity'] as $field)
                <label>{{ ucfirst($field) }}
                    <select name="{{ $field }}">
                        <option value="">All</option>
                        @foreach ($options[$field] as $value => $label)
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
        </div>
    </details>
    <button type="submit" class="workspace-button">Apply filters</button>
    @if (count($base) > 3 || $filters['period'] !== 'monthly')
        <a href="{{ $reset }}" class="rp-reset">Reset<span class="workspace-sr-only"> filters</span></a>
    @endif
</form>
@php
    $applied = array_filter([$options['association'][$filters['association'] ?? ''] ?? null,
        $options['project'][$filters['project'] ?? ''] ?? null, $options['municipality'][$filters['municipality'] ?? ''] ?? null,
        $options['commodity'][$filters['commodity'] ?? ''] ?? null, $filters['status'] ?? null]);
@endphp
@if ($applied)
    <p class="rp-applied">{{ implode(' · ', $applied) }}</p>
@endif
<dialog class="rp-dialog" aria-labelledby="rp-dialog-title">
    <header>
        <h2 id="rp-dialog-title">Filters</h2>
        <button type="button" aria-label="Close" data-dismiss><x-icon name="close" width="20" height="20" /></button>
    </header>
    <div data-dialog-content></div>
</dialog>
