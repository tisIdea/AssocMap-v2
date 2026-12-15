@extends('layouts.admin')

@use('App\Models\Municipality')

@section('title', $municipality->name)

@section('content')
    @php($status = $municipality->activityStatus())
    <x-admin.page-header :title="$municipality->name" :description="'Cebu · PSGC '.$municipality->psgc_code"
        :back="route('admin.areas.index')" back-label="Back to Area Management">
        <x-admin.status :active="$status === 'active'">{{ Municipality::ACTIVITY_STATUSES[$status] }}</x-admin.status>
        <span>{{ number_format($municipality->associations_count) }} {{ Str::plural('association', $municipality->associations_count) }}</span>
        <a class="workspace-button" href="{{ route('admin.areas.barangays.create', ['municipality_id' => $municipality->id]) }}"><x-workspace-icon name="plus" /> Add barangay</a>
    </x-admin.page-header>
    <x-admin.feedback :validation="false" />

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
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach ($barangays as $barangay)
                        <tr role="row">
                            <th scope="row" role="rowheader">{{ $barangay->name }}</th>
                            <td role="cell" data-label="PSGC code">{{ $barangay->psgc_code }}</td>
                            <td role="cell" data-label="Associations">{{ number_format($barangay->associations_count) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.record-table>
        @endif
        <x-admin.record-pagination :records="$barangays" label="Barangay pages" />
    </section>
@endsection
