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
        $url = fn ($params = []) => route($workspace.'.workspace.reports', $params + (isset($params['tab']) ? Arr::except($base, 'q') : $base));
        $detail = fn ($key, $params = []) => $url(['tab' => 'reports', 'report' => $key] + $params);
        $secondary = Arr::only($filters, ['from', 'to', 'status', 'municipality', 'commodity']);
        $range = match (true) {
            isset($filters['from'], $filters['to']) => $filters['from'].' to '.$filters['to'],
            isset($filters['from']) => 'From '.$filters['from'],
            isset($filters['to']) => 'Through '.$filters['to'],
            default => 'All dates',
        };
        $display = isset($limitMessage) ? [] : match ($tab) {
            'reports' => [$report, ...$report['sections']],
            'actions' => [$sections['followup']],
            'timeline' => [$dashboard['timeline']],
            'diagnostics' => [$sections['commodity'], $sections['coverage'], $sections['cycles']],
            default => [$sections['portfolio']],
        };
    @endphp

    <div class="rp-body">
        <header class="rp-heading">
            <div>
                <h1>Reports and Analytics</h1>
                <p>{{ $scope }} &middot; Manila time</p>
            </div>
            <div class="rp-actions">
                <span class="rp-range"><x-icon name="calendar" width="17" height="17" /> {{ $range }} · {{ ucfirst($filters['period']) }}</span>
                @if ($tab === 'reports' && $staff && !isset($limitMessage))
                    <div class="rp-actions" role="group" aria-label="Export {{ $types[$filters['report']] }}">
                        @foreach (config('reports.formats') as $format)
                            <a class="workspace-button workspace-button-secondary" href="{{ route($workspace.'.reports.export', ['format' => $format] + $base) }}">
                                <x-icon name="download" width="17" height="17" /> Export {{ strtoupper($format) }}
                            </a>
                        @endforeach
                    </div>
                @elseif ($tab === 'overview' && $staff && !isset($limitMessage))
                    <a href="{{ $detail('comprehensive') }}" class="workspace-button workspace-button-secondary"><x-icon name="download" width="17" height="17" /> Reports &amp; exports</a>
                @endif
            </div>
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
                @include('reports.summary')
                @if (in_array($tab, ['overview', 'diagnostics', 'timeline'], true))
                    @include('reports.dashboard')
                @endif
                @if ($tab === 'timeline')
                    @include('reports.timeline-search')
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
