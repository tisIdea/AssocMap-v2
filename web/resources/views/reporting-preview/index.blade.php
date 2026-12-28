@php
    $filters = $data['filters'];
    $options = $data['options'];
    $base = array_filter($filters, static fn ($value) => $value !== null && $value !== '');
    $base = array_intersect_key($base, array_flip(['role', 'association', 'project', 'municipality', 'commodity', 'from', 'to', 'period', 'type', 'q']));
    $tabs = ['overview' => 'Overview · Results', 'reports' => 'Reports', 'diagnostics' => 'Explore changes', 'predictions' => 'Future outlook', 'actions' => 'Follow-up actions', 'timeline' => 'Timeline'];
    $role = $filters['role'] ?? 'admin';
    $reportKey = request('report', 'comprehensive');
    $reportKey = is_string($reportKey) && isset($data['reports'][$reportKey]) ? $reportKey : 'comprehensive';
    $link = static fn(array $params = []) => route('reporting-preview.index', array_merge($base, ['tab' => $tab], $tab === 'reports' ? ['report' => $reportKey] : [], $params));
    $scope = $role === 'member' ? 'Own association' : ($role === 'field-officer' ? 'Assigned associations' : 'All associations');
    $format = static fn($number, int $precision = 0) => \App\Services\ReportingPreview\DecimalDisplay::format($number, $precision);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $tabs[$tab] }} — ASSOCMAP Reports &amp; Analytics</title>
    @vite(['resources/css/app.css', 'resources/css/reporting-preview.css', 'resources/js/reporting-preview.js'])
</head>
<body class="rp-body">
    <a class="rp-skip" href="#rp-main">Skip to analytics</a>
    <div class="rp-shell">
        <div class="rp-column">
            <header class="rp-topbar">
                <span class="rp-wordmark">ASSOCMAP</span>
                <h1>Reports &amp; Analytics</h1>
                <span class="rp-scope">{{ $scope }}</span>
                <span class="rp-data-source">Data source: Sample records</span>
            </header>
            <nav class="rp-tabs" aria-label="Reports and analytics pages">
                @foreach($tabs as $key => $label)
                    <a class="rp-tab rp-tab-{{ $key }}" href="{{ $link(['tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <form id="rp-filters" class="rp-filterbar" action="{{ route('reporting-preview.index') }}" method="get">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input type="hidden" name="role" value="{{ $role }}">
                @if($tab === 'reports')<input type="hidden" name="report" value="{{ $reportKey }}">@endif
                <div class="rp-filter-field">
                    <label for="period">Period</label>
                    <select id="period" name="period">
                        @foreach(['month' => 'Monthly', 'quarter' => 'Quarterly', 'year' => 'Yearly', 'custom' => 'Custom range'] as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['period'] ?? 'month') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="rp-filter-field"><label for="from">From</label><input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}"></div>
                <div class="rp-filter-field"><label for="to">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}"></div>
                @foreach(['association' => ['Association', 'associations'], 'project' => ['Project', 'projects'], 'commodity' => ['Commodity', 'commodities']] as $key => [$label, $plural])
                    <div class="rp-filter-field rp-flex-field">
                        <label for="rp-{{ $key }}">{{ $label }}</label>
                        <select name="{{ $key }}" id="rp-{{ $key }}">
                            <option value="">All {{ $plural }}</option>
                            @foreach($options[$key] ?? [] as $value => $text)
                                <option value="{{ $value }}" @selected((string)($filters[$key] ?? '') === (string)$value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <button class="rp-btn rp-primary" type="submit">Apply</button>
                <a class="rp-btn" href="{{ route('reporting-preview.index', ['tab' => $tab, 'role' => $role]) }}">Reset</a>
            </form>
            <div class="rp-layout">
                <main id="rp-main" class="rp-main">
                    <div class="rp-status" hidden role="alert" data-offline>Offline — Connection required to refresh reports.</div>
                    @if($tab === 'overview')
                        @include('reporting-preview.overview')
                    @elseif($tab === 'reports')
                        @include('reporting-preview.reports')
                    @elseif($tab === 'predictions')
                        @include('reporting-preview.predictions')
                    @elseif($tab === 'diagnostics')
                        @include('reporting-preview.diagnostics')
                    @elseif($tab === 'actions')
                        @include('reporting-preview.actions')
                    @else
                        @include('reporting-preview.timeline')
                    @endif
                </main>
                <aside class="rp-sidebar" aria-label="Advanced filters">
                    <section class="rp-panel rp-sidebar-panel">
                        <h2 class="rp-panel-title">Calendar</h2>
                        <div class="rp-calendar" data-calendar data-initial-date="{{ $filters['to'] ?? '' }}">
                            <div class="rp-calendar-head"><button class="rp-btn" type="button" data-calendar-prev aria-label="Previous month">‹</button><strong data-calendar-title></strong><button class="rp-btn" type="button" data-calendar-next aria-label="Next month">›</button></div>
                            <div class="rp-calendar-week" aria-hidden="true"><span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span></div>
                            <div class="rp-calendar-days" data-calendar-days></div>
                            <p class="rp-muted">Select a day to set the date range.</p>
                        </div>
                    </section>
                    <section class="rp-panel rp-sidebar-panel">
                        <h2 class="rp-panel-title">Advanced filters</h2>
                        <div class="rp-sidebar-content">
                            <div class="rp-filter-field"><label for="rp-municipality">Municipality</label><select form="rp-filters" name="municipality" id="rp-municipality"><option value="">All municipalities</option>@foreach($options['municipality'] ?? [] as $value => $text)<option value="{{ $value }}" @selected((string)($filters['municipality'] ?? '') === (string)$value)>{{ $text }}</option>@endforeach</select></div>
                            @if($tab === 'timeline')
                                <div class="rp-filter-field"><label for="rp-event-type">Activity type</label><select form="rp-filters" name="type" id="rp-event-type"><option value="">All activities</option>@foreach($options['type'] ?? ['deliveries'=>'Input delivery','trainings'=>'Training','cycle'=>'Production cycle','harvest'=>'Harvest','visits'=>'Monitoring visit','issues'=>'Issue','sales'=>'Sale','resolution'=>'Issue resolved'] as $value => $text)<option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $text }}</option>@endforeach</select></div>
                            @endif
                            <button form="rp-filters" class="rp-btn rp-primary" type="submit">Apply filters</button>
                        </div>
                    </section>
                    <section class="rp-panel rp-sidebar-panel">
                        <h2 class="rp-panel-title">Data legend</h2>
                        <div class="rp-legend rp-sidebar-content"><span><i class="rp-swatch rp-actual"></i> Recorded actual</span><span><i class="rp-swatch rp-target"></i> Planned estimate</span><span><i class="rp-swatch rp-forecast"></i> Validated forecast (when available)</span></div>
                    </section>
                </aside>
            </div>
        </div>
    </div>
</body>
</html>
