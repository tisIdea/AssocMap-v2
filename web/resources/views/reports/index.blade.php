@extends('layouts.'.$workspace)

@section('title', 'Reports and Analytics')

@push('styles')
    @vite('resources/css/reports.css')
@endpush
@push('scripts')
    @vite('resources/js/reports.js')
@endpush

@section('content')
    @php
        $tabs = ['overview' => 'Overview', 'reports' => 'Reports', 'diagnostics' => 'Diagnostics', 'actions' => 'Follow-up actions', 'timeline' => 'Timeline'];
        $tab = $filters['tab'];
        $base = Arr::except($filters, 'page');
        $index = route($workspace.'.workspace.reports');
        $reset = route($workspace.'.workspace.reports', Arr::only($base, ['tab', 'report']));
        $url = fn ($params = []) => route($workspace.'.workspace.reports', $params + $base);
        $display = isset($limitMessage) ? [] : match ($tab) {
            'reports' => [$report, ...$report['sections']],
            'actions' => [$sections['followup']],
            'timeline' => [$events],
            'diagnostics' => [$sections['commodity'], $sections['coverage'], $sections['cycles']],
            default => [$sections['portfolio']],
        };
    @endphp

    <div class="rp-body">
        <header class="rp-heading">
            <div>
                <h1>Reports and Analytics</h1>
                <p>{{ $scope }} &middot; Dates in Manila time</p>
            </div>
            @if ($tab === 'reports' && $staff && !isset($limitMessage))
                <div class="rp-actions" role="group" aria-label="Export {{ $types[$filters['report']] }}">
                    @foreach (config('reports.formats') as $format)
                        <a class="workspace-button workspace-button-secondary" href="{{ route($workspace.'.reports.export', ['format' => $format] + $base) }}">
                            <x-icon name="download" width="17" height="17" /> Export {{ strtoupper($format) }}
                        </a>
                    @endforeach
                </div>
            @endif
        </header>

        <div class="workspace-card rp-controls">
            <nav class="workspace-tabs" aria-label="Reports and analytics">
                @foreach ($tabs as $key => $label)
                    <a href="{{ $url(['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            @include('reports.filters')
        </div>

        @if ($errors->any() || isset($limitMessage))
            <div class="rp-alert" role="alert">
                {{ $limitMessage ?? $errors->first() }}
                <a href="{{ $index }}">Reset filters</a>
            </div>
        @endif

        @unless (isset($limitMessage))
            @if ($projects->isEmpty())
                <section class="workspace-card rp-no-projects">
                    <x-icon name="chart" width="32" height="32" />
                    <h2>No approved projects match this scope.</h2>
                    @if ($options['project']->isNotEmpty())
                        <p>Try another project or <a href="{{ $reset }}">reset the filters</a>.</p>
                    @else
                        <p>Reports will appear when an approved project is available to your account.</p>
                    @endif
                </section>
            @else
                <dl class="workspace-card rp-summary" aria-label="Summary for the selected scope">
                    @foreach ($report['summary'] as [$label, $value])
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd @class(['rp-unavailable' => $value === null])>{{ $value ?? 'Unavailable' }}</dd>
                        </div>
                    @endforeach
                </dl>

                @if (in_array($tab, ['overview', 'diagnostics', 'timeline'], true))
                    <div class="rp-panels">
                        <section class="workspace-card rp-panel">
                            <h2>Activity by period</h2>
                            @include('reports.chart', [
                                'rows' => $series, 'title' => 'Activity by period',
                                'columns' => ['actual' => ['Recorded events', 'actual']],
                            ])
                            @if ($series->count() === 1)
                                <p class="rp-hint">At least two periods with activity are needed for comparison.</p>
                            @endif
                        </section>
                        <section class="workspace-card rp-panel">
                            <h2>Current project status</h2>
                            <p class="rp-hint">{{ number_format($projects->count()) }} {{ Str::plural('approved project', $projects->count()) }}</p>
                            @php($counts = $status->pluck('actual', 'period'))
                            <dl class="rp-status">
                                @foreach (\App\Models\ProjectStatus::cases() as $state)
                                    @php($total = $counts->get($state->value, 0))
                                    <div>
                                        <dt>{{ $state->value }}</dt>
                                        <dd>
                                            <span aria-hidden="true"><i data-state="{{ $state->value }}" style="width: {{ 100 * $total / $projects->count() }}%"></i></span>
                                            <strong>{{ number_format($total) }}</strong>
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>
                        </section>
                    </div>
                @endif

                @if ($tab === 'diagnostics')
                    @if ($canFinance)
                        <section class="workspace-card rp-panel">
                            <h2>Verified amounts by period (PHP)</h2>
                            @include('reports.chart', [
                                'rows' => $sections['amounts']['rows'], 'title' => 'Verified amounts by period (PHP)',
                                'columns' => ['revenue' => ['Revenue', 'actual'], 'expense' => ['Expenses', 'expense']],
                            ])
                        </section>
                    @endif
                    <p class="rp-hint">Compare harvests within the same commodity, system, unit and weight basis. Density uses measurements saved with each cycle.</p>
                @endif

                @if (count($display) > 1)
                    <details class="workspace-card rp-jump">
                        <summary>Jump to a section ({{ count($display) }})</summary>
                        <nav aria-label="Report sections">
                            @foreach ($display as $table)
                                <a href="#report-section-{{ $loop->iteration }}">{{ $table['title'] }}</a>
                            @endforeach
                        </nav>
                    </details>
                @endif
                @foreach ($display as $table)
                    @include('reports.table', ['sectionId' => 'report-section-'.$loop->iteration])
                @endforeach
            @endif

            <details class="workspace-card rp-notes">
                <summary>How to read these results</summary>
                @foreach ($report['notes'] as $note)
                    <p>{{ $note }}</p>
                @endforeach
                <p>Unavailable means no recorded value. A dash indicates a field that does not apply. Monetary amounts are in Philippine pesos.</p>
            </details>
        @endunless
    </div>
@endsection
