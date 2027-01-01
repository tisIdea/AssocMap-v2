@php
    $officer = $project->association->currentFieldAssignment?->officer;
    $overviewUrl = route($showRoute, $project);
    $memberIssues = ! $staff && $tab === 'issues';
    $backUrl = $memberIssues
        ? route('member.workspace.issues')
        : route($indexRoute, $staff && $showRoute === 'admin.projects.show' ? [] : ['association_id' => $project->association_id]);
@endphp

<x-admin.page-header :title="$project->project_name" :back="$backUrl" :back-label="$memberIssues ? 'Back to Submit Issues' : 'Back to projects'"
    :description="implode(' · ', array_filter([$project->project_code, $project->association->name, $project->association->barangay?->municipality?->name]))">
    @if ($staff)
        <x-project-status :status="$project->workflow_status" />
    @else
        <x-slot:titleBadge>
            <x-project-status :status="$project->workflow_status" />
        </x-slot:titleBadge>
    @endif
    @if ($tab === 'overview' && ! $archived && in_array($project->workflow_status, [\App\Models\ProjectStatus::NotStarted, \App\Models\ProjectStatus::Ongoing], true))
        @can('importApproval', $project)
            <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute === 'admin.projects.show' ? 'admin.projects.create' : 'field-officer.projects.create', ['project' => $project->id]) }}">Add approved provision</a>
        @endcan
    @endif
</x-admin.page-header>
<x-admin.feedback />

<nav class="workspace-card workspace-tabs mb-5" aria-label="Project modules">
    @foreach ($tabs as $key => $label)
        @continue($key === 'history')
        @php
            $financeNavigation = in_array($tab, ['production', 'finance'], true) && in_array($key, ['production', 'finance'], true);
            $context = $financeNavigation ? request()->only(\App\Services\Project\FinanceWorkspace::PRODUCTION_CONTEXT) : [];
            if ($financeNavigation && $key === 'finance') {
                $context += request()->only(['finance_type', 'finance_page', 'finance_cycle']);
            }
        @endphp
        <a href="{{ $key === 'overview' ? $overviewUrl : route($showRoute, ['project' => $project, 'tab' => $key] + $context) }}"
            @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
@if (isset($tabs['history']) && ($tab === 'history' || ($tab === 'overview' && ! isset($continuation['eligibility']))))
    <div class="mb-4 text-sm">
        <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, ['project' => $project, 'tab' => 'history']) }}"
            @if ($tab === 'history') aria-current="page" @endif>Project Audit History</a>
    </div>
@endif

@if ($archived || $project->workflow_status === \App\Models\ProjectStatus::Completed)
    <p class="workspace-notice mb-4">{{ $archived ? 'This project is archived.' : 'This project is completed. Its records are read-only.' }}</p>
@endif

@if ($tab === 'overview')
    <div class="grid min-w-0 gap-4">
        <dl class="grid gap-3 sm:grid-cols-2 {{ $records['receipts'] ? 'xl:grid-cols-5' : 'xl:grid-cols-4' }}">
            <div class="workspace-card admin-record-panel">
                <dt class="admin-record-note">Commodity &amp; system</dt>
                <dd class="m-0 font-semibold break-words">{{ $project->commodity?->name ?? 'Commodity unavailable' }}</dd>
                <dd class="m-0">{{ $project->production_system ?? 'System unavailable' }}</dd>
            </div>
            <div class="workspace-card admin-record-panel">
                <dt class="admin-record-note">Actual start</dt>
                <dd class="m-0 font-semibold">{{ $project->actual_start_date?->format('M j, Y') ?? 'Pending' }}</dd>
            </div>
            @if ($records['receipts'])
                <div class="workspace-card admin-record-panel">
                    <dt class="admin-record-note">Approved inputs fully received</dt>
                    <dd class="m-0 font-semibold">{{ $records['receipts']->received }} of {{ $records['receipts']->approved }} lines</dd>
                </div>
            @endif
            @if ($records['sites'] !== null)
                <div class="workspace-card admin-record-panel">
                    <dt class="admin-record-note">Sites &amp; units</dt>
                    <dd class="m-0 font-semibold">{{ $records['sites'] }} {{ Str::plural('site', $records['sites']) }} · {{ $records['readyUnits'] }} ready {{ Str::plural('unit', $records['readyUnits']) }}</dd>
                    @if ($records['damagedSites'])
                        <dd class="m-0 text-red-900">{{ $records['damagedSites'] }} {{ Str::plural('site', $records['damagedSites']) }} with reported damage</dd>
                    @endif
                </div>
            @endif
            @if ($records['growingCycles'] !== null || $records['openIssues'] !== null)
                <div class="workspace-card admin-record-panel">
                    <dt class="admin-record-note">Monitoring</dt>
                    @if ($records['growingCycles'] !== null)
                        <dd class="m-0 font-semibold">{{ $records['growingCycles'] }} growing {{ Str::plural('cycle', $records['growingCycles']) }}</dd>
                    @endif
                    @if ($records['openIssues'] !== null)
                        <dd class="m-0">{{ $records['openIssues'] }} open {{ Str::plural('issue', $records['openIssues']) }}</dd>
                    @endif
                </div>
            @endif
        </dl>

        @if (isset($continuation['eligibility']))
            @include('projects.status-overview')
        @endif

        <div class="grid min-w-0 gap-4 xl:grid-cols-[3fr_2fr]">
            <section class="workspace-card admin-record-panel min-w-0 break-words" aria-labelledby="project-information">
                <div class="admin-record-panel-heading"><h2 id="project-information">Project information</h2></div>
                <dl class="admin-record-facts">
                    <div><dt>Beneficiary association</dt><dd>{{ $project->association->name }}</dd></div>
                    <div><dt>Association location</dt><dd>{{ collect([$project->association->barangay?->name, $project->association->barangay?->municipality?->name])->filter()->implode(', ') ?: '—' }}</dd></div>
                    <div><dt>Assigned Field Officer</dt><dd>{{ $officer ? trim($officer->first_name.' '.$officer->last_name) : 'Unassigned' }}</dd></div>
                    @if ($years->isNotEmpty())<div><dt>Program {{ Str::plural('year', $years->count()) }}</dt><dd>{{ $years->implode(', ') }}</dd></div>@endif
                    @if ($project->target_units !== null)<div><dt>Target units</dt><dd>{{ $project->target_units }} {{ $project->unit_label }}</dd></div>@endif
                    @if ($project->start_date)<div><dt>Planned start</dt><dd>{{ $project->start_date->format('M j, Y') }}</dd></div>@endif
                    @if ($project->end_date)<div><dt>End date</dt><dd>{{ $project->end_date->format('M j, Y') }}</dd></div>@endif
                </dl>
                @if ($project->project_description)
                    <p class="admin-project-description">{{ $project->project_description }}</p>
                @endif
            </section>
            <div class="grid min-w-0 content-start gap-4">
                @if ($project->relationLoaded('approvalDocument') && $project->approvalDocument)
                    <section class="workspace-card admin-record-panel" aria-labelledby="approval-summary">
                        <div class="admin-record-panel-heading"><h2 id="approval-summary">Approval document</h2></div>
                        <dl class="admin-record-facts">
                            @if ($project->approvalDocument->reference_number)
                                <div><dt>Reference</dt><dd class="break-words">{{ $project->approvalDocument->reference_number }}</dd></div>
                            @endif
                            @if ($project->approvalDocument->issue_date)
                                <div><dt>Issued</dt><dd>{{ $project->approvalDocument->issue_date->format('M j, Y') }}</dd></div>
                            @endif
                        </dl>
                        <a class="workspace-button workspace-button-secondary text-sm" href="{{ route('admin.projects.approval.download', $project) }}">View approval PDF</a>
                    </section>
                @endif
                @if (isset($tabs['sites']))
                    <section class="workspace-card admin-record-panel" aria-labelledby="project-locations">
                        <div class="admin-record-panel-heading"><h2 id="project-locations">Project locations</h2></div>
                        @if ($canAddFirstSite)
                            @include('projects.first-site')
                        @elseif ($records['sites'] > 0 && ! $archived)
                            <a class="workspace-button workspace-button-secondary text-sm" href="{{ route($staff ? 'project-map.index' : 'member.project-map.index', ['project' => $project->id]) }}">Open project map</a>
                        @else
                            <p>{{ $records['sites'] ? 'See Sites & Units for recorded locations.' : 'No project sites have been recorded.' }}</p>
                        @endif
                    </section>
                @endif
            </div>
        </div>
    </div>
@elseif ($tab === 'inputs')
    @include('projects.inventory')
@elseif ($tab === 'sites')
    @if ($canAddFirstSite)
        <section class="workspace-card admin-record-panel" aria-labelledby="first-site-heading">
            <div class="admin-record-panel-heading"><h2 id="first-site-heading">Site Readiness</h2></div>
            @include('projects.first-site')
        </section>
    @else
        @include('projects.sites-units')
    @endif
@elseif ($tab === 'production')
    @include('projects.production')
@elseif ($tab === 'finance')
    @include('projects.finance')
@elseif ($tab === 'trainings')
    @include('projects.trainings', $records)
@elseif ($tab === 'issues')
    @include('projects.issues')
@elseif ($tab === 'visits')
    @include('projects.visits')
@else
    @include('projects.overview-records')
@endif
