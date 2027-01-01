@php($destinations = ['portfolio', 'coverage', 'production', 'visits', 'followup', 'sales', 'sales'])
<section class="workspace-card rp-kpis" aria-label="Summary for the selected scope">
    <dl class="rp-summary">
        @foreach ($report['summary'] as [$label, $value])
            <div class="workspace-linked-record">
                <dt><a href="{{ $detail($destinations[$loop->index]) }}">{{ $label }}</a></dt>
                <dd @class(['rp-unavailable' => $value === null])>{{ $value ?? 'Unavailable' }}</dd>
            </div>
        @endforeach
    </dl>
    <div class="rp-completion workspace-linked-record">
        <a id="rp-complete-label" href="{{ $detail('portfolio', ['status' => \App\Models\ProjectStatus::Completed->value]) }}">Completed projects</a>
        <progress aria-labelledby="rp-complete-label" value="{{ $dashboard['completed'] }}" max="{{ $projects->count() }}"></progress>
        <strong>{{ $dashboard['completed'] }} of {{ $projects->count() }}</strong>
    </div>
</section>
