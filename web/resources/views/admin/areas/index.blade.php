@extends('layouts.admin')

@use('App\Models\Municipality')

@section('title', 'Area Management')
@section('admin-mobile-context', 'Area Management')
@section('main-class', 'admin-area-page')

@section('content')
    <p class="admin-area-mobile-context" aria-hidden="true">Administration / Area Management</p>
    <x-admin.page-header title="Area Management" description=" " class="admin-area-heading">
        <a class="workspace-button" href="{{ route('admin.areas.barangays.create') }}" data-area-dialog-trigger>
            <x-workspace-icon name="area" /> Add Area
        </a>
    </x-admin.page-header>

    <form method="GET" action="{{ route('admin.areas.index') }}" class="admin-area-filters" role="search" aria-label="Filter Cebu municipalities">
        <div class="admin-field admin-area-search">
            <label for="q" class="workspace-sr-only">Search by municipality or barangay</label>
            <x-icon name="search" width="16" height="16" />
            <input type="search" id="q" name="q" value="{{ $search }}" maxlength="100" placeholder="Search Cebu municipality…">
        </div>
        <div class="admin-area-scope" role="group" aria-label="Municipality scope">
            <label>
                <input class="workspace-sr-only" type="radio" name="municipalities" value="with-barangays" @checked(! $showAll)>
                <span>Covered Municipalities</span>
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
            <button class="workspace-button workspace-button-secondary" type="submit">Apply filters</button>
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
                        <th scope="col" role="columnheader">PSGC Code</th>
                        <th scope="col" role="columnheader">Barangays</th>
                        <th scope="col" role="columnheader">Associations</th>
                        <th scope="col" role="columnheader">Status</th>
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
                            <td role="cell" class="admin-area-code"><span aria-hidden="true">PSGC </span>{{ $municipality->psgc_code }}</td>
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

    <dialog class="admin-area-dialog" id="admin-add-area" aria-labelledby="admin-add-area-title"
        @if ($errors->hasAny(['municipality_id', 'name', 'psgc_code'])) data-area-dialog-reopen @endif>
        <header class="admin-area-dialog-heading">
            <div>
                <h2 id="admin-add-area-title">Add Area</h2>
                <p>Register a barangay under an existing Cebu municipality.</p>
            </div>
            <form method="dialog">
                <button class="workspace-button workspace-button-secondary" type="submit" aria-label="Close Add Area">×</button>
            </form>
        </header>
        <div class="admin-area-dialog-body">
            <h3>Add Barangay</h3>
            @include('admin.areas.barangay-form', ['municipalities' => $barangayMunicipalities, 'selectedMunicipality' => null, 'dialog' => true])
        </div>
    </dialog>
@endsection
