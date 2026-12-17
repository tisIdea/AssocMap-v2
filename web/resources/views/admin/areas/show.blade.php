@extends('layouts.admin')

@use('App\Models\Municipality')

@section('title', $municipality->name)
@section('admin-mobile-context', 'Area Management')
@section('main-class', 'admin-area-page')

@section('content')
    @php($status = $municipality->activityStatus())
    <p class="admin-record-back"><a href="{{ route('admin.areas.index') }}">← Back to Area Management</a></p>
    <header class="dashboard-heading admin-area-heading admin-area-detail-heading">
        <div>
            <div class="admin-area-title">
                <h1>{{ $municipality->name }}</h1>
                <span class="admin-area-status admin-area-status-{{ $status }}">{{ Municipality::ACTIVITY_STATUSES[$status] }}</span>
            </div>
            <p>Cebu Province · PSGC {{ $municipality->psgc_code }} · {{ number_format($barangays->total()) }} {{ Str::plural('barangay', $barangays->total()) }} · {{ number_format($municipality->associations_count) }} {{ Str::plural('association', $municipality->associations_count) }}</p>
        </div>
        <div class="admin-record-actions">
            @if ($barangays->total() > 0)
                <a class="workspace-button workspace-button-secondary" href="{{ route('admin.associations.create', ['municipality_id' => $municipality->id]) }}">Establish Association</a>
            @endif
            <a class="workspace-button" href="{{ route('admin.areas.barangays.create', ['municipality_id' => $municipality->id]) }}" data-area-inline-trigger>
                <x-workspace-icon name="plus" /> Add Barangay
            </a>
        </div>
    </header>
    <x-admin.feedback :validation="false" />

    <div class="admin-area-detail-grid">
        <section class="workspace-card admin-record-panel" aria-labelledby="barangays-heading">
            <div class="admin-record-panel-heading">
                <h2 id="barangays-heading">Barangays</h2>
                <p>{{ $barangays->total() }} {{ Str::plural('barangay', $barangays->total()) }}</p>
            </div>
            @if ($barangays->isEmpty())
                <p class="admin-record-empty">{{ $barangays->total() === 0 ? 'No barangays are recorded for this municipality.' : 'No barangays are recorded on this page.' }}</p>
            @else
                <x-admin.record-table :label="'Barangays in '.$municipality->name" class="admin-compact-table admin-area-table">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th scope="col" role="columnheader">Barangay</th>
                            <th scope="col" role="columnheader">PSGC code</th>
                            <th scope="col" role="columnheader">Associations</th>
                            <th scope="col" role="columnheader">Action</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        @foreach ($barangays as $barangay)
                            <tr role="row">
                                <th scope="row" role="rowheader">{{ $barangay->name }}</th>
                                <td role="cell" data-label="PSGC code"><code>{{ $barangay->psgc_code }}</code></td>
                                <td role="cell" data-label="Associations">{{ number_format($barangay->associations_count) }}</td>
                                <td role="cell"><a href="{{ route('admin.associations.create', ['municipality_id' => $municipality->id, 'barangay_id' => $barangay->id]) }}" aria-label="Establish association in {{ $barangay->name }}">Establish Association</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-admin.record-table>
            @endif
            <x-admin.record-pagination :records="$barangays" label="Barangay pages" />
        </section>
        <section class="workspace-card admin-record-panel" id="admin-area-inline" aria-labelledby="add-barangay-heading">
            <div class="admin-record-panel-heading">
                <div>
                    <h2 id="add-barangay-heading">Add Barangay</h2>
                    <p>Register a barangay and its required PSGC code.</p>
                </div>
            </div>
            @include('admin.areas.barangay-form', ['municipalities' => $barangayMunicipalities, 'selectedMunicipality' => $municipality])
        </section>
    </div>
@endsection
