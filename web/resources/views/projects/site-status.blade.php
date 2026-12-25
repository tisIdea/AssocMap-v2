@extends('layouts.'.$workspace)

@section('title', 'Project Site Status')

@section('content')
    <x-admin.page-header title="Project Site Status" description="Monitor project implementation, site conditions and issues requiring attention." />
    <x-admin.feedback heading="Check the filters and try again." />

    @unless (isset($sites))
        <div class="admin-form-alert" role="alert">
            Project site status could not be loaded. <a href="{{ $index }}">Try again</a>
        </div>
    @else
        @php
            $statuses = array_column(\App\Models\ProjectStatus::cases(), 'value');
            array_splice($statuses, 1, 0, ['In Preparation']);
            $options = [
                'municipality_id' => ['Municipality', $municipalities],
                'association_id' => ['Association', $associations],
                'status' => ['Project Status', $statuses],
                'condition' => ['Site Condition', ['Ready', 'Damaged']],
                'installation' => ['Installation Progress', ['Not Started', 'In Progress', 'Completed']],
                'flag' => ['Monitoring Flag', \App\Services\Project\ProjectSiteStatusDirectory::FLAGS],
            ];
            $summary = ['Total Sites' => $stats->total, 'Ready Sites' => $stats->total - $stats->damaged,
                'Damaged Sites' => $stats->damaged, 'Sites Requiring Attention' => $stats->attention];
        @endphp
        <div class="grid min-w-0 gap-5" data-site-status>
            <div class="admin-association-page grid grid-cols-2 gap-3 md:grid-cols-4">
                @foreach ($summary as $label => $count)
                    <section class="admin-association-summary-card">
                        <h2>{{ $label }}</h2>
                        <strong class="tabular-nums">{{ $count }}</strong>
                    </section>
                @endforeach
            </div>
            <section class="workspace-card admin-record-panel min-w-0">
                @unless ($siteId)
                    <nav class="admin-record-tabs" aria-label="Project site views">
                        @foreach (['map' => 'Map View', 'table' => 'Table View'] as $mode => $label)
                            <a href="{{ route(request()->route()->getName(), ['view' => $mode] + $filters) }}"
                               @if ($mapView === ($mode === 'map')) aria-current="page" @endif>{{ $label }}</a>
                        @endforeach
                    </nav>
                @endunless
                <form method="get" action="{{ $index }}" role="search" aria-label="Filter project sites"
                      class="grid grid-cols-2 items-end gap-3 xl:grid-cols-4">
                    <input type="hidden" name="view" value="{{ $mapView ? 'map' : 'table' }}">
                    <div class="admin-field col-span-2 min-w-0 xl:col-span-1">
                        <label for="site-search">Search sites</label>
                        <input id="site-search" type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Name, code or location">
                    </div>
                    @foreach ($options as $key => [$label, $choices])
                        <div class="admin-field min-w-0">
                            <label for="site-{{ $key }}">{{ $label }}</label>
                            <select id="site-{{ $key }}" name="{{ $key }}" class="w-full">
                                <option value="">All</option>
                                @foreach ($choices as $value => $choice)
                                    @php($value = is_array($choices) ? $choice : $value)
                                    <option value="{{ $value }}" @selected((string) ($filters[$key] ?? '') === (string) $value)>{{ $choice }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <div class="admin-record-actions col-span-2 xl:col-span-1">
                        <button class="workspace-button" type="submit">Search</button>
                        <a href="{{ $mapView ? $index : $index.'?view=table' }}">Reset Filters</a>
                    </div>
                </form>
            </section>

            @if ($mapView && $sites->isNotEmpty())
                @include('projects.site-status-map')
            @elseif ($sites->isEmpty())
                <div class="workspace-card admin-record-panel">
                    <p class="admin-record-empty">{{ $stats->total ? 'No sites on this page.' : ($filters ? 'No sites match these filters.' : 'No project sites are registered in your scope yet.') }}</p>
                </div>
            @else
                <section aria-label="Project site results" class="min-w-0">
                    <table role="table" aria-label="Project site status" class="block w-full table-fixed text-left text-sm xl:table">
                        <thead role="rowgroup" class="max-xl:sr-only bg-slate-100 text-xs">
                            <tr role="row">
                                @foreach (['Project Site' => 'w-[17%]', 'Association' => 'w-[14%]', 'Project' => 'w-[16%]', 'Project Status' => 'w-[12%]', 'Site Condition' => 'w-[10%]', 'Installation Progress' => 'w-[12%]', 'Monitoring Flags' => ''] as $label => $width)
                                    <th role="columnheader" scope="col" class="p-3 {{ $width }}">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody role="rowgroup" class="grid gap-3 sm:grid-cols-2 xl:table-row-group">
                            @foreach ($sites as $site)
                                <tr role="row" data-project-status="{{ $site->status }}" class="workspace-card grid min-w-0 gap-2 p-4 align-top wrap-anywhere xl:table-row">
                                    <th role="rowheader" scope="row" class="text-base font-semibold xl:p-3 xl:text-sm">
                                        {{ $site->name }}
                                        <span class="admin-record-note block font-normal">{{ $site->barangay }}, {{ $site->municipality }}</span>
                                    </th>
                                    <td role="cell" class="xl:p-3"><span aria-hidden="true" class="admin-record-note block xl:hidden">Association</span>{{ $site->association }}</td>
                                    <td role="cell" class="xl:p-3">
                                        <span aria-hidden="true" class="admin-record-note block xl:hidden">Project</span>{{ $site->project_name }}
                                        <span class="admin-record-note block">{{ $site->project_code }}</span>
                                    </td>
                                    @foreach (['Project Status' => $site->status, 'Site Condition' => $site->condition, 'Installation Progress' => $site->installation] as $label => $value)
                                        <td role="cell" class="flex flex-wrap items-center justify-between gap-1 xl:table-cell xl:p-3">
                                            <span aria-hidden="true" class="admin-record-note xl:hidden">{{ $label }}</span>
                                            <x-admin.status :class="match ($value) {
                                                'Ready', 'Ongoing' => 'bg-green-100! text-green-900!',
                                                'In Preparation', 'In Progress' => 'bg-blue-100! text-blue-900!',
                                                'Suspended' => 'bg-amber-100! text-amber-900!',
                                                'Completed' => 'bg-purple-100! text-purple-900!',
                                                'Damaged' => 'bg-red-100! text-red-900!',
                                                default => 'bg-gray-100! text-gray-800!',
                                            }">{{ $value }}</x-admin.status>
                                        </td>
                                    @endforeach
                                    <td role="cell" class="xl:p-3">
                                        <span aria-hidden="true" class="admin-record-note block xl:hidden">Monitoring Flags</span>
                                        <div class="flex flex-wrap gap-1">
                                            @forelse ($site->flags as $flag)
                                                <x-admin.status :class="str_starts_with($flag, 'Critical') || $flag === 'Harvest Overdue'
                                                    ? 'bg-red-100! text-red-900!' : 'bg-amber-100! text-amber-900!'">{{ $flag }}</x-admin.status>
                                            @empty
                                                <span class="admin-record-note">No active alerts</span>
                                            @endforelse
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="admin-record-note mt-3">Showing {{ $sites->firstItem() }}–{{ $sites->lastItem() }} of {{ $sites->total() }} sites</p>
                </section>
            @endif
            @unless ($mapView)
                <x-admin.record-pagination :records="$sites" label="Project site pages" />
            @endunless
        </div>
    @endunless
@endsection
