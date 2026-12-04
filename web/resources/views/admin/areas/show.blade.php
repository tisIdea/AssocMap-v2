@extends('layouts.admin')

@use('App\Models\Municipality')

@section('title', $municipality->name)

@section('content')
    @php($status = $municipality->activityStatus())
    <x-admin.page-header :title="$municipality->name" :description="'Cebu · PSGC '.$municipality->psgc_code"
        :back="route('admin.areas.index')" back-label="Back to Area Management">
        <x-admin.status :active="$status === 'active'">{{ Municipality::ACTIVITY_STATUSES[$status] }}</x-admin.status>
        <span>{{ number_format($municipality->associations_count) }} {{ Str::plural('association', $municipality->associations_count) }}</span>
    </x-admin.page-header>
    <x-admin.feedback :validation="false" />

    <section class="workspace-card admin-record-panel" aria-labelledby="barangays-heading">
        <div class="admin-record-panel-heading">
            <h2 id="barangays-heading">Barangays</h2>
            <p>{{ $barangays->total() }} {{ Str::plural('barangay', $barangays->total()) }}</p>
        </div>
        @if ($barangays->isEmpty())
            <p class="admin-record-empty">No barangays are recorded on this page.</p>
        @else
            <ul class="admin-record-list" role="list">
                @foreach ($barangays as $barangay)
                    <li class="admin-record-row">
                        <strong>{{ $barangay->name }}</strong>
                        <dl class="admin-record-facts"><div><dt>PSGC code</dt><dd>{{ $barangay->psgc_code }}</dd></div></dl>
                    </li>
                @endforeach
            </ul>
        @endif
        <x-admin.record-pagination :records="$barangays" label="Barangay pages" />
    </section>
@endsection
