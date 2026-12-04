@extends('layouts.admin')

@use('App\Models\Municipality')

@section('title', 'Area Management')

@section('content')
    <x-admin.page-header title="Area Management">
        <a class="workspace-button" href="{{ route('admin.areas.barangays.create') }}"><x-workspace-icon name="plus" /> Add barangay</a>
    </x-admin.page-header>

    <section class="workspace-card admin-record-panel" aria-labelledby="municipalities-heading">
        <x-admin.record-filters :action="route('admin.areas.index')" :search="$search"
            label="Search by municipality or barangay" :filtered="$showAll || $coverage !== ''">
            <div class="admin-field">
                <label for="municipalities">Municipalities</label>
                <select id="municipalities" name="municipalities">
                    <option value="with-barangays" @selected(! $showAll)>With barangays</option>
                    <option value="all" @selected($showAll)>All municipalities</option>
                </select>
            </div>
            <div class="admin-field">
                <label for="coverage">Project activity</label>
                <select id="coverage" name="coverage">
                    <option value="">All statuses</option>
                    @foreach (Municipality::ACTIVITY_STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected($coverage === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </x-admin.record-filters>

        <div class="admin-record-panel-heading">
            <h2 id="municipalities-heading">Cebu municipalities</h2>
            <p>{{ $municipalities->total() }} {{ Str::plural('municipality', $municipalities->total()) }}</p>
        </div>
        @if ($municipalities->isEmpty())
            <p class="admin-record-empty">No municipalities match these filters.</p>
        @else
            <ul class="admin-record-list" role="list">
                @foreach ($municipalities as $municipality)
                    @php($status = $municipality->activityStatus())
                    <li class="admin-record-row">
                        <a class="admin-record-name" href="{{ route('admin.areas.show', $municipality) }}">{{ $municipality->name }}</a>
                        <dl class="admin-record-facts">
                            <div><dt>Project activity</dt><dd><x-admin.status :active="$status === 'active'">{{ Municipality::ACTIVITY_STATUSES[$status] }}</x-admin.status></dd></div>
                            <div><dt>Associations</dt><dd>{{ number_format($municipality->associations_count) }}</dd></div>
                            <div><dt>Barangays</dt><dd>{{ number_format($municipality->barangays_count) }}</dd></div>
                        </dl>
                    </li>
                @endforeach
            </ul>
        @endif
        <x-admin.record-pagination :records="$municipalities" label="Municipality pages" />
    </section>
@endsection
