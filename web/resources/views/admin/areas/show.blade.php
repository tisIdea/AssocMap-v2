@extends('layouts.admin')

@section('title', $municipality->name)

@section('content')
    <p class="admin-record-back"><a href="{{ route('admin.areas.index') }}">Back to Areas</a></p>
    <header class="dashboard-heading">
        <div>
            <h1>{{ $municipality->name }}</h1>
            <p>Cebu &middot; PSGC {{ $municipality->psgc_code }}</p>
        </div>
        <span @class(['admin-record-badge', 'admin-record-badge-active' => $municipality->is_active])>Coverage {{ $municipality->is_active ? 'Active' : 'Inactive' }}</span>
    </header>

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
