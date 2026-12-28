@php
    $metrics = $data['metrics'];
    $production = collect($data['production']);
    $fresh = $production->filter(fn($row) => ($row['weight_basis'] ?? 'fresh') === 'fresh')->values();
    $dry = $production->filter(fn($row) => ($row['weight_basis'] ?? 'fresh') === 'dry')->values();
    $unknown = $production->filter(fn($row) => $row['weight_basis'] === 'unknown')->values();
    $issues = collect($data['issues']);
    $resolvedDays = $issues->filter(fn($row) => ($row['status'] ?? '') === 'resolved' && isset($row['days']))->pluck('days')->median();
@endphp
<div class="rp-page-heading"><h2>Overview</h2><span>{{ $filters['from'] ?? '' }} – {{ $filters['to'] ?? '' }}</span></div>
    <section class="rp-panel rp-accent-amber mb-2" aria-labelledby="follow-up-title">
        <h2 id="follow-up-title" class="rp-panel-title">Needs follow-up <a href="{{ $link(['tab' => 'reports', 'report' => 'follow-ups']) }}">All {{ count($data['followUps']) }} items ↗</a></h2>
        <div class="rp-table-region" tabindex="0" aria-label="Suggested follow-up actions">
            <table class="rp-table">
                <thead><tr><th scope="col">Item</th><th scope="col">Why flagged</th><th scope="col">Suggested next step</th></tr></thead>
                <tbody>
                    @forelse(array_slice($data['followUps'], 0, 4) as $item)
                        <tr><td><strong>{{ $item['title'] }}</strong><small>{{ $item['project'] }}</small></td><td>{{ $item['reason'] }}</td><td><a href="{{ $link(['tab' => 'reports', 'report' => $item['report'], 'from' => min($filters['from'], $item['date'] ?? $filters['from'])]) }}">{{ $item['action'] }}</a></td></tr>
                    @empty
                        <tr><td colspan="3">No follow-up items for this selection.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
<div class="rp-dashboard">
    <section class="rp-panel rp-span-3">
        <h2 class="rp-panel-title">Project overview</h2>
        <div class="rp-metric-body">
            <div class="rp-kpi"><strong data-metric="projects">{{ $format($metrics['projects']) }}</strong><span>Projects in current scope</span></div>
            <dl class="rp-stats">
                    @foreach(['active_projects' => 'Ongoing projects', 'completed_projects' => 'Completed projects', 'open_issues' => 'Open issues reported in period', 'visits' => 'Monitoring visits'] as $key => $label)
                    <div><dt>{{ $label }}</dt><dd data-metric="{{ $key }}">{{ $format($metrics[$key]) }}</dd></div>
                @endforeach
            </dl>
        </div>
    </section>
    <section class="rp-panel rp-span-6 rp-accent-blue">
        <h2 class="rp-panel-title">Production performance <a href="{{ $link(['tab'=>'reports','report'=>'production']) }}">Report ↗</a></h2>
        <div class="rp-panel-content">
            <div class="rp-comparison"><div><span>Recorded actual · fresh kg</span><strong data-metric="harvested_kg">{{ $format($metrics['harvested_kg'], 2) }}</strong></div><div><span>Original estimate · kg, basis unspecified</span><strong data-metric="target_kg">{{ $format($metrics['target_kg'], 2) }}</strong></div></div>
            <p class="rp-inline-note">Estimates have no recorded weight basis, so totals and comparisons are unavailable. Individual estimates appear in the production report.</p>
            @include('reporting-preview.chart', ['rows'=>$fresh,'kind'=>'bar','unit'=>'kg','series'=>['actual'=>['Actual fresh kg','actual']]])
            @if($dry->isNotEmpty())<div class="rp-inline-note"><strong>Dry actual · kg</strong> — {{ $format($metrics['harvest_by_basis']['dry'] ?? null,2) }}</div>@endif
            @if($unknown->isNotEmpty())<div class="rp-inline-note"><strong>Unknown basis actual · kg</strong> — {{ $format($metrics['harvest_by_basis']['unknown'] ?? null,2) }}</div>@endif
        </div>
    </section>
    <section class="rp-panel rp-span-3 rp-accent-green">
        <h2 class="rp-panel-title">Project status distribution</h2>
        <div class="rp-panel-content">
            @include('reporting-preview.chart', ['rows'=>$data['statuses'],'axis'=>'status','axisLabel'=>'Status','kind'=>'horizontal','unit'=>'projects','series'=>['count'=>['Projects','actual']]])
        </div>
    </section>
    <section class="rp-panel rp-span-4 rp-accent-blue">
        <h2 class="rp-panel-title">Production trend</h2>
        <div class="rp-panel-content">
            @include('reporting-preview.chart', ['rows'=>$fresh,'kind'=>'line','unit'=>'kg','series'=>['actual'=>['Fresh actual','actual']]])
            @if($dry->isNotEmpty())
                @include('reporting-preview.chart', ['rows'=>$dry,'kind'=>'line','unit'=>'kg','series'=>['actual'=>['Dry actual','dry']]])
            @endif
        </div>
    </section>
    <section class="rp-panel rp-span-4 rp-accent-green">
        <h2 class="rp-panel-title">Revenue trend <a href="{{ $link(['tab'=>'reports','report'=>'revenue']) }}">Report ↗</a></h2>
        <div class="rp-panel-content">
            <div class="rp-comparison"><div><span>Verified gross sales</span><strong data-metric="gross_revenue">₱{{ $format($metrics['gross_revenue'],2) }}</strong></div><div><span>Verified expenses</span><strong data-metric="expenses">₱{{ $format($metrics['expenses'],2) }}</strong></div></div>
            @include('reporting-preview.chart', ['rows'=>$data['revenue'],'kind'=>'line','unit'=>'PHP','series'=>['gross'=>['Verified gross','actual'],'expenses'=>['Verified expenses','expense']]])
        </div>
    </section>
    <section class="rp-panel rp-span-4 rp-accent-purple">
        <h2 class="rp-panel-title">Commodity performance</h2>
        <div class="rp-panel-content">
            @forelse(collect($data['commodities'])->groupBy('weight_basis') as $basis => $rows)
                <h3 class="rp-subtitle">{{ ucfirst($basis) }} weight · kg</h3>
                @include('reporting-preview.chart', ['rows'=>$rows,'axis'=>'name','axisLabel'=>'Commodity','kind'=>'horizontal','unit'=>'kg','series'=>['actual'=>['Actual','actual'],'target'=>['Estimate','target']]])
            @empty<p class="rp-empty">No commodity activity recorded.</p>@endforelse
        </div>
    </section>
    <section class="rp-panel rp-span-6 rp-accent-amber">
        <h2 class="rp-panel-title">Delivery accomplishment <a href="{{ $link(['tab'=>'reports','report'=>'deliveries']) }}">Report ↗</a></h2>
        <div class="rp-table-region rp-limited" tabindex="0">
            <table class="rp-table"><thead><tr><th>Project / item</th><th>Approved</th><th>Received in period</th><th>Balance through end date</th><th>Last receipt in period</th></tr></thead><tbody>
                @forelse($data['deliveries'] as $row)<tr><td><strong>{{ $row['item'] }}</strong><small>{{ $row['project'] }}</small></td><td>{{ $format($row['approved'],2) }} {{ $row['unit'] }}</td><td>{{ $format($row['received'],2) }}</td><td>{{ $format($row['remaining'],2) }}</td><td>{{ $row['last_received_on'] ?? '—' }}</td></tr>@empty<tr><td colspan="5">No matching recorded inputs.</td></tr>@endforelse
            </tbody></table>
        </div>
        <p class="rp-inline-note">Delivery delay unavailable without a verified item-level schedule.</p>
    </section>
    <section class="rp-panel rp-span-6 rp-accent-red">
        <h2 class="rp-panel-title">Issue resolution <a href="{{ $link(['tab'=>'reports','report'=>'issues']) }}">Report ↗</a></h2>
        <div class="rp-panel-content"><div class="rp-comparison"><div><span>Open issues reported in period</span><strong>{{ $format($metrics['open_issues']) }}</strong></div><div><span>Median resolution time</span><strong>{{ $resolvedDays === null ? '—' : $format($resolvedDays,1).' days' }}</strong></div></div></div>
        <div class="rp-table-region rp-limited" tabindex="0"><table class="rp-table"><thead><tr><th>Issue / project</th><th>Severity</th><th>Status</th><th>Reported</th></tr></thead><tbody>
            @forelse($data['issues'] as $row)<tr><td><strong>{{ $row['title'] }}</strong><small>{{ $row['project'] }}</small></td><td>{{ ucfirst($row['severity'] ?? 'Unspecified') }}</td><td><span class="rp-status-label">{{ ucfirst($row['status']) }}</span></td><td>{{ substr($row['submitted_at'],0,10) }}</td></tr>@empty<tr><td colspan="4">No matching official issues.</td></tr>@endforelse
        </tbody></table></div>
    </section>
    <section class="rp-panel rp-span-6 rp-accent-green">
        <h2 class="rp-panel-title">Geographic coverage <a href="{{ $link(['tab'=>'reports','report'=>'geography']) }}">Report ↗</a></h2>
        <div class="rp-panel-content">
            @if(!empty($data['sites']))
                <div class="rp-site-map" data-site-map>
                    <canvas aria-label="Geographic site coordinates" role="img"></canvas>
                    <ol class="rp-site-list">@foreach($data['sites'] as $site)<li data-longitude="{{ $site['longitude'] }}" data-latitude="{{ $site['latitude'] }}"><strong>{{ $site['name'] }}</strong> · {{ $site['municipality'] }}</li>@endforeach</ol>
                    <p class="rp-muted">Project site coordinates</p>
                </div>
            @endif
            @include('reporting-preview.chart',['rows'=>$data['geography'],'axis'=>'municipality','axisLabel'=>'Municipality','kind'=>'horizontal','unit'=>'sites','series'=>['sites'=>['Project sites','actual']]])
        </div>
    </section>
    <section class="rp-panel rp-span-6 rp-accent-purple rp-recent-activity">
        <h2 class="rp-panel-title">Recent project activity <a href="{{ $link(['tab'=>'timeline']) }}">Full timeline ↗</a></h2>
        <div class="rp-feed rp-feed-preview" tabindex="0" aria-label="Recent recorded activity" data-feed>
            @include('reporting-preview.events',['events'=>array_slice($data['timeline'],0,12),'compact'=>true])
        </div>
    </section>
</div>
