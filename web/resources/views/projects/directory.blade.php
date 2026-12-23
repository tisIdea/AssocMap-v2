@php
    $assignedDirectory = $assignedDirectory ?? false;
    $memberDirectory = $memberDirectory ?? false;
    $action = route($indexRoute);
    $canRegister = isset($createRoute) && $associations->isNotEmpty()
        && auth('web')->user()->can('reviewApprovals', \App\Models\Project::class);
    $selectedFilters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
@endphp

<x-admin.page-header :title="$title" :description="$description">
    @if ($canRegister)
        <a class="workspace-button" href="{{ route($createRoute, $associationFilter ? ['association' => $associationFilter->id] : []) }}">
            <x-workspace-icon name="plus" /> Register approved project
        </a>
    @endif
</x-admin.page-header>
<x-admin.feedback />

<div class="grid min-w-0 gap-5">
    @if ($assignedDirectory && $associations->isNotEmpty())
        <nav class="admin-record-tabs flex flex-wrap" aria-label="Assigned associations">
            <a href="{{ route($indexRoute, \Illuminate\Support\Arr::except($selectedFilters, 'association_id')) }}" @if (! $associationFilter) aria-current="page" @endif>Overview</a>
            @foreach ($associations as $association)
                <a href="{{ route($indexRoute, array_merge($selectedFilters, ['association_id' => $association->id])) }}"
                    @if ($associationFilter?->is($association)) aria-current="page" @endif>{{ $association->name }}</a>
            @endforeach
        </nav>
        @if ($associationFilter)
            <section class="workspace-card admin-record-panel">
                <h2>{{ $associationFilter->name }}</h2>
                <p>{{ $associationFilter->barangay?->municipality?->name }}</p>
                <a class="admin-record-name" href="{{ route('field-officer.associations.show', $associationFilter) }}">View association profile</a>
            </section>
        @else
            <dl class="grid grid-cols-2 gap-3 md:grid-cols-4">
                @foreach (['Assigned projects' => $stats->sum(), 'Ongoing' => $stats->get('Ongoing', 0), 'Not Started' => $stats->get('Not Started', 0), 'Suspended' => $stats->get('Suspended', 0)] as $label => $count)
                    <div class="workspace-card admin-record-panel">
                        <dt class="admin-record-note">{{ $label }}</dt>
                        <dd class="m-0 text-xl font-semibold tabular-nums">{{ $count }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
    @endif

    <section class="workspace-card admin-record-panel">
        <form method="GET" action="{{ $action }}" role="search" aria-label="Find projects" class="grid grid-cols-2 items-end gap-3 xl:grid-cols-4">
            <div class="admin-field col-span-2 min-w-0 xl:col-span-1">
                <label for="project-search">Search projects</label>
                <input type="search" id="project-search" name="q" value="{{ $search }}" maxlength="100" placeholder="Name, code or location">
            </div>
            @foreach ([
                'association_id' => ['Association', $associations->pluck('name', 'id')],
                'commodity_id' => ['Commodity', $commodities->pluck('name', 'id')],
                'status' => ['Status', collect(\App\Models\ProjectStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->value])],
                'municipality_id' => ['Municipality', $municipalities->pluck('name', 'id')],
                'program_year' => ['Program year', $years->mapWithKeys(fn ($year) => [$year => $year])],
                'attention' => ['Monitoring', collect(['active' => 'Active projects', 'open-issues' => 'With open issues'])],
            ] as $key => [$label, $options])
                @continue($options->isEmpty() || ($key === 'attention' && ($memberDirectory || $assignedDirectory)))
                <div class="admin-field min-w-0">
                    <label for="project-{{ $key }}">{{ $label }}</label>
                    <select id="project-{{ $key }}" name="{{ $key }}" class="w-full">
                        <option value="">All</option>
                        @foreach ($options as $value => $option)
                            <option value="{{ $value }}" @selected((string) ($filters[$key] ?? '') === (string) $value)>{{ $option }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
            <div class="admin-record-actions col-span-2 xl:col-span-1">
                <button class="workspace-button" type="submit">Search</button>
                @if ($selectedFilters)
                    <a href="{{ $action }}">Clear filters</a>
                @endif
            </div>
        </form>
    </section>

    @if ($projects->isEmpty())
        <section class="workspace-card admin-record-panel">
            <p class="admin-record-empty">{{ $selectedFilters || $projects->total() ? 'No projects match this view.' : 'No projects are available yet.' }}</p>
            <x-admin.record-pagination :records="$projects" label="Project pages" />
        </section>
    @else
        <section aria-label="Project results">
            @if (! $memberDirectory)
                <div class="workspace-card hidden overflow-hidden xl:block">
                    <table class="w-full table-fixed text-left text-sm">
                        <thead class="bg-slate-100 text-xs">
                            <tr>
                                <th scope="col" class="w-[31%] p-3">Project</th>
                                <th scope="col" class="w-[23%] p-3">Association</th>
                                <th scope="col" class="w-[18%] p-3">Commodity &amp; System</th>
                                <th scope="col" class="w-[15%] p-3">Status</th>
                                <th scope="col" class="p-3">{{ $assignedDirectory ? 'Updated' : 'Field Officer' }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($projects as $project)
                                @php($officer = $project->association->currentFieldAssignment?->officer)
                                <tr class="border-t border-slate-200 align-top">
                                    <td class="p-3 break-words">
                                        <a class="admin-record-name" href="{{ route($showRoute, $project) }}">{{ $project->project_name }}</a>
                                        <p class="admin-record-note">{{ $project->project_code }} @if ($project->program_year) &middot; FY {{ $project->program_year }} @endif</p>
                                    </td>
                                    <td class="p-3 break-words">{{ $project->association->name }}
                                        <p class="admin-record-note">{{ $project->association->barangay?->municipality?->name }}</p>
                                    </td>
                                    <td class="p-3 break-words">{{ $project->commodity?->name ?? '—' }}<p class="admin-record-note">{{ $project->production_system }}</p></td>
                                    <td class="p-3"><x-project-status :status="$project->workflow_status" />
                                        @if ($project->archived_at || $project->association->archived_at)<p class="admin-record-note">Archived</p>@endif
                                    </td>
                                    <td class="p-3 break-words">{{ $assignedDirectory
                                        ? $project->updated_at?->timezone('Asia/Manila')->format('M j, Y')
                                        : ($officer ? trim($officer->first_name.' '.$officer->last_name) : 'Unassigned') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <ul class="m-0 grid list-none gap-3 p-0 sm:grid-cols-2 {{ $memberDirectory ? 'xl:grid-cols-3' : 'xl:hidden' }}" role="list">
                @foreach ($projects as $project)
                    <li class="workspace-card admin-record-panel min-w-0 break-words">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="admin-record-note">{{ $project->project_code }}</span>
                            <x-project-status :status="$project->workflow_status" />
                        </div>
                        <h2><a class="admin-record-name" href="{{ route($showRoute, $project) }}">{{ $project->project_name }}</a></h2>
                        <p>{{ $project->association->name }}</p>
                        <dl class="admin-record-facts">
                            <div><dt>Municipality</dt><dd>{{ $project->association->barangay?->municipality?->name ?? '—' }}</dd></div>
                            <div><dt>Commodity</dt><dd>{{ $project->commodity?->name ?? '—' }}</dd></div>
                            @if ($project->program_year)<div><dt>Program year</dt><dd>{{ $project->program_year }}</dd></div>@endif
                            @if ($project->archived_at || $project->association->archived_at)<div><dt>Record</dt><dd>Archived</dd></div>@endif
                        </dl>
                    </li>
                @endforeach
            </ul>
            <p class="admin-record-note mt-3">Showing {{ $projects->firstItem() }}–{{ $projects->lastItem() }} of {{ $projects->total() }} projects</p>
            <x-admin.record-pagination :records="$projects" label="Project pages" />
        </section>
    @endif
</div>
