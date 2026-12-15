@extends('layouts.admin')

@use('App\Models\Municipality')

@section('title', 'Area Management')

@section('content')
    <x-admin.page-header title="Area Management" description="Cebu municipalities, barangays, and association coverage." class="admin-area-heading">
        <a class="workspace-button" href="{{ route('admin.areas.barangays.create') }}"><x-workspace-icon name="plus" /> Add Barangay</a>
    </x-admin.page-header>

    <form method="GET" action="{{ route('admin.areas.index') }}" class="admin-area-filters" role="search" aria-label="Filter Cebu municipalities">
        <div class="admin-field admin-area-search">
            <label for="q" class="workspace-sr-only">Search by municipality or barangay</label>
            <input type="search" id="q" name="q" value="{{ $search }}" maxlength="100" placeholder="Search municipality or barangay">
        </div>
        <div class="admin-area-scope" role="group" aria-label="Municipality scope">
            <label>
                <input class="workspace-sr-only" type="radio" name="municipalities" value="with-barangays" @checked(! $showAll)>
                <span>With Barangays</span>
            </label>
            <label>
                <input class="workspace-sr-only" type="radio" name="municipalities" value="all" @checked($showAll)>
                <span>All Municipalities</span>
            </label>
        </div>
        <div class="admin-field">
            <label for="coverage" class="workspace-sr-only">Project activity</label>
            <select id="coverage" name="coverage">
                <option value="">All Statuses</option>
                @foreach (Municipality::ACTIVITY_STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected($coverage === $value)>{{ Str::headline($label) }}</option>
                @endforeach
            </select>
        </div>
        <div class="admin-record-actions">
            <button class="workspace-button" type="submit">Apply filters</button>
        </div>
        <div class="admin-record-actions admin-area-summary">
            @if ($showAll || $coverage !== '' || $search !== '')
                <a href="{{ route('admin.areas.index') }}">Clear filters</a>
            @endif
            <p class="admin-area-total">{{ number_format($municipalities->total()) }} {{ Str::plural('municipality', $municipalities->total()) }}</p>
        </div>
    </form>

    <section aria-label="Cebu municipalities">
        @if ($municipalities->isEmpty())
            <p class="admin-record-empty">No municipalities match these filters.</p>
        @else
            <x-admin.record-table label="Cebu municipalities" class="admin-compact-table admin-area-table admin-area-results">
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col" role="columnheader">Municipality</th>
                        <th scope="col" role="columnheader">Barangays</th>
                        <th scope="col" role="columnheader">Associations</th>
                        <th scope="col" role="columnheader">Project activity</th>
                        <th scope="col" role="columnheader" class="admin-area-row-action">Action</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach ($municipalities as $municipality)
                        @php($status = $municipality->activityStatus())
                        <tr role="row">
                            <th scope="row" role="rowheader">
                                <a class="admin-record-name" href="{{ route('admin.areas.show', $municipality) }}">{{ $municipality->name }}</a>
                            </th>
                            <td role="cell" class="admin-area-metric">{{ number_format($municipality->barangays_count) }}<span>{{ Str::plural('barangay', $municipality->barangays_count) }}</span></td>
                            <td role="cell" class="admin-area-metric">{{ number_format($municipality->associations_count) }}<span>{{ Str::plural('association', $municipality->associations_count) }}</span></td>
                            <td role="cell" class="admin-area-activity">
                                <span class="admin-area-status admin-area-status-{{ $status }}">{{ Str::headline(Municipality::ACTIVITY_STATUSES[$status]) }}</span>
                            </td>
                            <td role="cell" class="admin-area-row-action">
                                <a href="{{ route('admin.areas.show', $municipality) }}" aria-label="Open {{ $municipality->name }}">Open Municipality</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.record-table>
        @endif
        <x-admin.record-pagination :records="$municipalities" label="Municipality pages" />
    </section>
@endsection
