@extends('layouts.'.$workspace)
@section('title','Reports and Analytics')
@push('styles')
    @vite('resources/css/reports.css')
@endpush
@push('scripts')
    @vite('resources/js/reports.js')
@endpush

@section('content')
@php
    $tabs=['overview'=>'Overview','reports'=>'Reports','diagnostics'=>'Diagnostics','actions'=>'Follow-up actions','timeline'=>'Timeline'];
    $tab=$filters['tab'];
    $base=collect($filters)->except('page')->all();
    $url=fn($params=[])=>route($workspace.'.workspace.reports',$params+$base);
    $format=fn($value)=>$value??'Unavailable';
    $display=isset($limitMessage)?[]:match($tab){
        'reports'=>[$report,...$report['sections']],
        'actions'=>[$sections['followup']],
        'timeline'=>[$events],
        'diagnostics'=>[$sections['commodity'],$sections['coverage'],$sections['cycles']],
        default=>[$sections['portfolio']],
    };
@endphp
<header class="dashboard-heading">
    <div><h1>Reports and Analytics</h1><p>{{ $scope }} &middot; Dates follow Asia/Manila</p></div>
</header>
<div class="rp-body">
    <nav class="rp-tabs" aria-label="Reports and analytics">
        @foreach($tabs as $key=>$label)
            <a class="rp-tab" href="{{ $url(['tab'=>$key]) }}" @if($tab===$key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if($errors->any())
        <div role="alert">{{ $errors->first() }} <a href="{{ route($workspace.'.workspace.reports') }}">Reset filters</a></div>
    @endif
    <form data-report-filters class="rp-filterbar" action="{{ route($workspace.'.workspace.reports') }}" method="get">
        <input type="hidden" name="tab" value="{{ $tab }}">
        @if($tab==='reports')
            <label>Report<select name="report">@foreach($types as $value=>$label)
                <option value="{{ $value }}" @selected($filters['report']===$value)>{{ $label }}</option>
            @endforeach</select></label>
        @endif
        @foreach($options as $field=>$items)
            <label>{{ ucfirst($field) }}<select name="{{ $field }}"><option value="">All</option>
                @foreach($items as $value=>$label)<option value="{{ $value }}" @selected((string)($filters[$field]??'')===(string)$value)>{{ $label }}</option>@endforeach
            </select></label>
        @endforeach
        <label>Current status<select name="status"><option value="">All</option>
            @foreach(\App\Models\ProjectStatus::cases() as $state)<option @selected(($filters['status']??null)===$state->value)>{{ $state->value }}</option>@endforeach
        </select></label>
        @foreach(['from','to'] as $date)
            <label>{{ ucfirst($date) }}<input type="date" name="{{ $date }}" value="{{ $filters[$date]??'' }}"></label>
        @endforeach
        <label>Group by<select name="period">@foreach(['monthly','quarterly','yearly'] as $period)
            <option value="{{ $period }}" @selected($filters['period']===$period)>{{ ucfirst($period) }}</option>
        @endforeach</select></label>
        <button type="submit" class="workspace-button">Apply filters</button>
        <a href="{{ route($workspace.'.workspace.reports',['tab'=>$tab]) }}">Reset filters</a>
    </form>
    @isset($limitMessage)
        <p role="alert">{{ $limitMessage }}</p>
    @else
    <dl class="rp-summary">
        @foreach($report['summary'] as [$label,$value])
            <div><dt>{{ $label }}</dt><dd>{{ $value??'Unavailable' }}</dd></div>
        @endforeach
    </dl>
    @if($projects->isEmpty())<p class="rp-empty">No approved projects match this scope.</p>@endif
    @if($tab==='reports' && $staff)
        <div class="rp-exports">
            <strong>Export {{ $types[$filters['report']] }}</strong>
            @foreach(config('reports.formats') as $formatKey)
                <a class="workspace-button" href="{{ route($workspace.'.reports.export',['format'=>$formatKey]+$base) }}">{{ strtoupper($formatKey) }}</a>
            @endforeach
        </div>
    @endif
    @if(in_array($tab,['overview','diagnostics','timeline'],true))
        <div class="rp-panels">
            <section>
                <h2>Activity by period</h2>
                @include('reports.chart',['rows'=>$series,'series'=>['actual'=>['Recorded events','actual']]])
                @if($series->count()<2)<p>At least two periods with activity are needed for comparison.</p>@endif
            </section>
            <section>
                <h2>Current project status</h2>
                @include('reports.chart',['rows'=>$status,'axisLabel'=>'Status','series'=>['actual'=>['Projects','actual']]])
            </section>
        </div>
    @endif
    @if($tab==='diagnostics' && $canFinance)
        <section class="rp-section">
            <h2>Verified amounts by period (PHP)</h2>
            @include('reports.chart',['rows'=>$sections['amounts']['rows'],'series'=>['revenue'=>['Revenue','actual'],'expense'=>['Expenses','expense']]])
        </section>
    @endif
    @if($tab==='diagnostics')
        <p>Compare harvests within the same commodity, system, unit and weight basis. Density uses measurements saved with each cycle.</p>
    @endif
    @foreach($display as $table)
        @include('reports.table')
    @endforeach
    <details class="rp-notes"><summary>How to read these results</summary>
        @foreach($report['notes'] as $note)<p>{{ $note }}</p>@endforeach
        <p>Unavailable means no recorded value. A dash indicates a field that does not apply. Monetary amounts are in Philippine pesos.</p>
    </details>
    @endisset
</div>
@endsection
