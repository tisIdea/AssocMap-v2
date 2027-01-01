<section class="workspace-card rp-group">
    <header class="rp-group-head">
        <h2>Project overview</h2>
        <a href="{{ $detail('portfolio') }}">Project portfolio <x-icon name="arrow-right" width="16" height="16" /></a>
    </header>
    <div class="rp-panels">
        <section class="rp-panel">
            <h3><a class="rp-panel-link" href="{{ $tab === 'timeline' ? '#report-section-1' : $url(['tab' => 'timeline']) }}">Activity by period</a></h3>
            @include('reports.chart', [
                'rows' => $series->take(-24), 'title' => 'Activity by period',
                'columns' => ['actual' => ['Recorded events', 'actual']],
            ])
            @if ($series->isNotEmpty())
                <p class="rp-hint">Showing up to 24 periods with activity.</p>
            @endif
        </section>
        @include('reports.distribution', [
            'title' => 'Current project status', 'unit' => 'project', 'destination' => $detail('portfolio'),
            'counts' => $status->pluck('actual', 'period'),
            'labels' => array_column(\App\Models\ProjectStatus::cases(), 'value', 'value'),
        ])
    </div>
</section>
@if (in_array($tab, ['overview', 'diagnostics'], true))
    <section class="workspace-card rp-group">
        <header class="rp-group-head">
            <h2>Production and harvest</h2>
            <a href="{{ $detail('production') }}">Production report <x-icon name="arrow-right" width="16" height="16" /></a>
        </header>
        <div class="rp-panels">
            @include('reports.trend', $charts['harvest'] + ['kind' => 'bar', 'destination' => $detail('production')])
            <section class="rp-panel workspace-linked-record">
                <h3>Commodity performance</h3>
                @include('reports.commodities')
                <a class="rp-more" href="{{ $detail('commodity') }}">View by period</a>
            </section>
        </div>
    </section>
    <section class="workspace-card rp-group">
        <header class="rp-group-head">
            <h2>Monitoring and corrective actions</h2>
            <a href="{{ $detail('issues') }}">Issue report <x-icon name="arrow-right" width="16" height="16" /></a>
        </header>
        <div class="rp-panels">
            <section class="rp-panel">
                <h3><a class="rp-panel-link" href="{{ $detail('visits') }}">Monitoring visits</a></h3>
                @include('reports.chart', ['title' => 'Monitoring visits', 'rows' => $dashboard['visits']->take(-24),
                    'columns' => ['actual' => ['Recorded visits', 'fresh']]])
                @if ($dashboard['visits']->count() > 24)
                    <span class="rp-hint">Showing the latest 24 periods with visits.</span>
                @endif
            </section>
            @include('reports.distribution', ['title' => 'Current issue status', 'unit' => 'issue', 'counts' => $issueCounts, 'destination' => $detail('issues'),
                'labels' => ['open' => 'Open', 'resolved' => 'Resolved']])
        </div>
        @if ($issueCounts->sum())
            <div class="rp-severity">
                <strong>Severity</strong>
                @foreach (['critical', 'high', 'medium', 'low', 'unrated'] as $level)
                    @if ($dashboard['severities']->get($level))
                        <span>{{ ucfirst($level) }} <b>{{ $dashboard['severities'][$level] }}</b></span>
                    @endif
                @endforeach
                <span>Corrective action recorded <b>{{ $dashboard['corrective'] }} of {{ $issueCounts->sum() }}</b></span>
            </div>
        @endif
    </section>
    <section class="workspace-card rp-group">
        <header class="rp-group-head">
            <h2>Follow-up actions</h2>
            <a href="{{ $url(['tab' => 'actions']) }}">View all ({{ count($sections['followup']['rows']) }}) <x-icon name="arrow-right" width="16" height="16" /></a>
        </header>
        <div @class(['rp-panels' => $canInventory])>
            <section class="rp-panel">
                <h3>Needs attention</h3>
                @if (count($dashboard['attention']))
                    <p class="rp-hint">Up to five items, with critical and high-severity issues first, then the earliest dates.</p>
                @endif
                <ul class="rp-attention">
                    @forelse ($dashboard['attention'] as $row)
                        <li class="workspace-linked-record">
                            <div>
                                <strong>{{ $row['reason'] }}</strong>
                                @if ($row['severity'])<span class="rp-severity-label">{{ ucfirst($row['severity']) }}</span>@endif
                                <small>{{ $row['project'] }} · {{ $row['date'] ?? 'Date unavailable' }}</small>
                            </div>
                            <a href="{{ $detail($row['source'], ['project' => $row['project_id']]) }}">{{ $row['action'] }}</a>
                        </li>
                    @empty
                        <li class="rp-empty">No follow-ups in this selection.</li>
                    @endforelse
                </ul>
            </section>
            @if ($canInventory)
                <section class="rp-panel workspace-linked-record">
                    <h3>Delivery accomplishment</h3>
                    @if (count($dashboard['deliveries']))
                        <p class="rp-hint">Accepted through the end date, against approved quantities. Showing up to five items.</p>
                    @endif
                    @forelse ($dashboard['deliveries'] as $row)
                        <div class="rp-delivery">
                            <div><strong>{{ $row['item'] }}</strong><b>{{ $row['percent'] === null ? 'Unavailable' : $row['percent'].'%' }}</b></div>
                            @if ($row['percent'] !== null)
                                <progress value="{{ min(100, $row['percent']) }}" max="100" aria-label="{{ $row['item'] }} received"></progress>
                            @endif
                            <small>{{ $row['received'] }} of {{ $row['approved'] ?? '—' }} {{ $row['unit'] }} · {{ $row['project'] }}</small>
                        </div>
                    @empty
                        <p class="rp-empty">No approved deliveries in this selection.</p>
                    @endforelse
                    <a class="rp-more" href="{{ $detail('delivery') }}">All delivery records</a>
                </section>
            @endif
        </div>
    </section>
@endif
@if ($canFinance && isset($charts['finance']))
    <section class="workspace-card rp-group">
        <header class="rp-group-head"><h2>Sales and expenses</h2><a href="{{ $detail('sales') }}">Sales report <x-icon name="arrow-right" width="16" height="16" /></a></header>
        @include('reports.trend', $charts['finance'] + ['destination' => $detail('sales')])
    </section>
@endif
@if ($tab === 'diagnostics')
    <p class="rp-hint">Compare harvests within the same commodity, system, unit and weight basis. Density uses measurements saved with each cycle.</p>
@endif
