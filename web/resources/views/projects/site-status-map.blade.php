@push('scripts')
    @vite('resources/js/site-status-map.js')
@endpush

<div class="gis-workspace-grid" data-status-map>
    <section class="workspace-card admin-record-panel gis-results">
        <div class="admin-record-panel-heading">
            <h2>Site map</h2>
            <p>{{ number_format($stats->total) }} {{ Str::plural('site', $stats->total) }}</p>
        </div>
        <p class="admin-record-note">Select a pin for site details. If the map is unavailable, use Table View.</p>
        <div class="gis-map-frame">
            <div class="gis-leaflet" data-gis-map role="region" aria-label="Project site status map"></div>
            <x-map-controls />
        </div>
        <details class="mt-3 text-sm" open>
            <summary class="cursor-pointer font-semibold">Map legend</summary>
            <ul class="status-key">
                @foreach ($statuses as $status)
                    <li><span data-pin-status="{{ $status }}" aria-hidden="true"></span>{{ $status }}</li>
                @endforeach
            </ul>
            <ul class="status-key">
                @foreach (['danger' => 'Damaged or Critical Issue', 'warning' => 'Unresolved Issue or Delayed Start',
                    'today' => 'Harvest Due Today', 'overdue' => 'Harvest Overdue'] as $key => $label)
                    <li>
                        <svg data-alert-icon="{{ $key }}" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                            @if ($key === 'today')
                                <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 2v6m10-6v6M3 11h18"/>
                            @elseif ($key === 'overdue')
                                <circle cx="12" cy="12" r="9"/><path d="M12 6v6l4 2"/>
                            @else
                                <path d="M12 3 2 21h20L12 3Zm0 6v5m0 3v.1"/>
                            @endif
                        </svg>{{ $label }}
                    </li>
                @endforeach
            </ul>
        </details>
    </section>
    <aside class="workspace-card admin-record-panel gis-details" aria-label="Site details">
        <div class="admin-record-panel-heading"><h2>Site details</h2></div>
        <div class="admin-field">
            <label for="status-site">Project Site</label>
            <select id="status-site" class="w-full">
                <option value="">Select a site</option>
                @foreach ($sites as $site)
                    <option value="{{ $site->id }}" data-site="{{ json_encode(Arr::only((array) $site, [
                        'name', 'latitude', 'longitude', 'barangay', 'municipality', 'association', 'project_name',
                        'project_code', 'status', 'condition', 'installation', 'flags', 'icons',
                    ]), JSON_THROW_ON_ERROR) }}">{{ $site->name }} · {{ $site->project_code }}</option>
                @endforeach
            </select>
        </div>
        <div data-site-details hidden tabindex="-1" class="mt-4 wrap-anywhere" aria-live="polite">
            <h3 data-field="name"></h3>
            <dl class="admin-record-facts gis-location-facts">
                @foreach (['location' => 'Location', 'association' => 'Association', 'project' => 'Project',
                    'status' => 'Project Status', 'condition' => 'Site Condition', 'installation' => 'Installation Progress',
                    'flags' => 'Monitoring Flags'] as $key => $label)
                    <div><dt>{{ $label }}</dt><dd data-field="{{ $key }}"></dd></div>
                @endforeach
            </dl>
        </div>
    </aside>
</div>
