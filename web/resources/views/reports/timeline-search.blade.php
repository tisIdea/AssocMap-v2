<form class="workspace-card rp-search rp-controls" action="{{ $index }}" method="get" data-rp-submit>
    @foreach (Arr::except($base, 'q') as $key => $value)
        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
    @endforeach
    <label for="rp-query">Search timeline</label>
    <input type="search" id="rp-query" name="q" maxlength="100" placeholder="Project, association, date or activity" value="{{ $filters['q'] ?? '' }}">
    <button type="submit" class="workspace-button">Search</button>
    @if (isset($filters['q']))
        <a href="{{ $url(['q' => null]) }}">Clear search</a>
        <p class="rp-hint">Search filters the activity list only. Charts and totals cover the full selection.</p>
    @endif
</form>
