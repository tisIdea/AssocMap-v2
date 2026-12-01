@extends('layouts.admin')

@section('title', 'Areas')

@section('content')
    <header class="dashboard-heading">
        <div>
            <h1>Areas</h1>
            <p>Browse Cebu municipalities, their stored coverage status, and available barangay records.</p>
        </div>
    </header>

    <section class="workspace-card admin-record-panel" aria-labelledby="municipalities-heading">
        <x-admin.record-filters :action="route('admin.areas.index')" :search="$search"
            label="Search by municipality or barangay" :filtered="$coverage !== ''">
            <div class="admin-field">
                <label for="coverage">Coverage status</label>
                <select id="coverage" name="coverage">
                    <option value="">All statuses</option>
                    <option value="active" @selected($coverage === 'active')>Active</option>
                    <option value="inactive" @selected($coverage === 'inactive')>Inactive</option>
                </select>
            </div>
        </x-admin.record-filters>

        <div class="admin-record-panel-heading">
            <h2 id="municipalities-heading">Cebu municipalities</h2>
            <p>{{ $municipalities->total() }} {{ Str::plural('municipality', $municipalities->total()) }}</p>
        </div>
        @if ($municipalities->isEmpty())
            <p class="admin-record-empty">{{ $search !== '' || $coverage !== '' ? 'No municipalities match these filters.' : 'No Cebu municipalities have been recorded yet.' }}</p>
        @else
            <ul class="admin-record-list" role="list">
                @foreach ($municipalities as $municipality)
                    <li class="admin-record-row">
                        <a class="admin-record-name" href="{{ route('admin.areas.show', $municipality) }}">{{ $municipality->name }}</a>
                        <dl class="admin-record-facts">
                            <div><dt>Coverage</dt><dd><span @class(['admin-record-badge', 'admin-record-badge-active' => $municipality->is_active])>{{ $municipality->is_active ? 'Active' : 'Inactive' }}</span></dd></div>
                            <div><dt>Barangays</dt><dd>{{ number_format($municipality->barangays_count) }}</dd></div>
                        </dl>
                    </li>
                @endforeach
            </ul>
        @endif
        <x-admin.record-pagination :records="$municipalities" label="Municipality pages" />
    </section>
@endsection
