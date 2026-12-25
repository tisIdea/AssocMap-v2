<form class="gis-filters" method="GET" action="{{ route($indexRoute) }}" role="search" aria-label="Search project locations">
    <input type="hidden" name="view" value="{{ $filters['view'] }}">
    <div class="admin-field gis-search">
        <label for="gis-search">Search locations</label>
        <input id="gis-search" type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Site, project, association, or area">
    </div>
    <div class="admin-field">
        <label for="gis-project">Project</label>
        <select id="gis-project" name="project">
            <option value="">All projects</option>
            @foreach ($projects as $option)
                <option value="{{ $option->id }}" @selected(($filters['project'] ?? null) == $option->id)>{{ $option->project_name }} ({{ $option->project_code }})</option>
            @endforeach
        </select>
    </div>
    @unless ($memberMap)
        <div class="admin-field">
            <label for="gis-association">Association</label>
            <select id="gis-association" name="association">
                <option value="">All associations</option>
                @foreach ($projects->unique('association_id') as $option)
                    <option value="{{ $option->association_id }}" @selected(($filters['association'] ?? null) == $option->association_id)>{{ $option->association_name }}</option>
                @endforeach
            </select>
        </div>
    @endunless
    <div class="admin-field">
        <label for="gis-area">Site municipality</label>
        <select id="gis-area" name="area">
            <option value="">All areas</option>
            @foreach ($areas as $area)
                <option value="{{ $area->id }}" @selected(($filters['area'] ?? null) == $area->id)>{{ $area->name }}</option>
            @endforeach
        </select>
    </div>
    @foreach (['species' => ['Commodity', 'species'], 'system' => ['Farming method', 'production_system']] as $key => [$label, $field])
        <div class="admin-field">
            <label for="gis-{{ $key }}">{{ $label }}</label>
            <select id="gis-{{ $key }}" name="{{ $key }}">
                <option value="">All {{ $key === 'species' ? 'commodities' : 'methods' }}</option>
                @foreach ($projects->pluck($field)->filter()->unique()->sort() as $value)
                    <option value="{{ $value }}" @selected(($filters[$key] ?? '') === $value)>{{ $value }}</option>
                @endforeach
            </select>
        </div>
    @endforeach
    @unless ($memberMap)
        <div class="admin-field">
            <label for="gis-publication">Publication status</label>
            <select id="gis-publication" name="publication">
                <option value="">All statuses</option>
                <option value="published" @selected(($filters['publication'] ?? null) === 'published')>Published</option>
                <option value="unpublished" @selected(($filters['publication'] ?? null) === 'unpublished')>Unpublished</option>
            </select>
        </div>
    @endunless
    <div class="admin-record-actions">
        <button class="workspace-button" type="submit">Apply filters</button>
        @if (count($filters) > 1)
            <a href="{{ route($indexRoute, ['view' => $filters['view']]) }}">Clear filters</a>
        @endif
    </div>
</form>
