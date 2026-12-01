@props(['action', 'search', 'label', 'filtered' => false])

<form method="GET" action="{{ $action }}" class="admin-record-filters" role="search">
    <div class="admin-field">
        <label for="q">{{ $label }}</label>
        <input type="search" id="q" name="q" value="{{ $search }}" maxlength="100">
    </div>
    {{ $slot }}
    <div class="admin-record-actions">
        <button class="workspace-button" type="submit">Search</button>
        @if ($filtered || $search !== '')
            <a href="{{ $action }}">Clear filters</a>
        @endif
    </div>
</form>
