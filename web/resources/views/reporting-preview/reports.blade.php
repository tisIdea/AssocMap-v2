@php($selected = $data['reports'][$reportKey])
<div class="rp-page-heading"><h2>Reports</h2><span>{{ $scope }}</span></div>
<div class="rp-report-layout">
    <nav class="rp-panel rp-report-nav" aria-label="Available reports">
        <h2 class="rp-panel-title">Report selection</h2>
        @foreach($data['reports'] as $key => $report)
            <a href="{{ $link(['report'=>$key]) }}" @if($reportKey === $key) aria-current="page" @endif><x-icon name="receipt" />{{ $report['title'] }}</a>
        @endforeach
    </nav>
    <section class="rp-panel rp-report-preview" aria-labelledby="report-title">
        <h2 class="rp-panel-title">Report details <span>{{ count($selected['rows']) }} records</span></h2>
        @if($role !== 'member')
            <div class="rp-report-controls"><a class="rp-btn rp-primary" href="{{ $link(['export'=>'pdf']) }}">Export PDF</a><a class="rp-btn rp-export" href="{{ $link(['export'=>'xlsx']) }}">Export Excel</a></div>
        @endif
        <div class="rp-paper">
            <div class="rp-paper-header">
                <img class="rp-paper-logo" src="{{ asset('images/brand/assocmap-logo-256.png') }}" alt="AssocMap">
                <div><span>BFAR Region VII · SAAD</span><h2 id="report-title">{{ $selected['title'] }}</h2></div>
            </div>
            <dl class="rp-report-meta">@foreach($metadata as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>
            @if($selected['summary'])
                <h3 class="rp-subtitle">Report summary</h3>
                <dl class="rp-report-meta">@foreach($selected['summary'] as [$label, $value])<div><dt>{{ $label }}</dt><dd>{{ $value ?? 'Unavailable' }}</dd></div>@endforeach</dl>
            @endif
            @foreach($selected['notes'] as $note)<p class="rp-inline-note">{{ $note }}</p>@endforeach
            @include('reporting-preview.report-table', ['section' => $selected])
            @foreach($selected['sections'] ?? [] as $section)
                <h3 class="rp-subtitle mt-4">{{ $section['title'] }} ({{ count($section['rows']) }} records)</h3>
                @include('reporting-preview.report-table', ['section' => $section])
            @endforeach
        </div>
    </section>
</div>
