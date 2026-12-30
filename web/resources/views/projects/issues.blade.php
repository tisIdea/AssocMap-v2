@php
    $issueParams = ['project' => $project, 'tab' => 'issues'] + ($records->currentPage() > 1 ? ['page' => $records->currentPage()] : []);
    $canAssess = $issue && $issue['category'] !== 'production_loss' && $continuation['canAssess'] && $issue['status'] === \App\Models\ProjectIssueStatus::Open;
    $canResolve = $canAssess && $issue['severity'] && filled($issue['corrective_action']) && filled($issue['follow_up'])
        && $issue['investigated_by'] && $issue['investigated_at'];
@endphp

@vite('resources/js/project-continuation.js')

<section class="project-inventory project-continuation" data-continuation
    @if ($issue) data-continuation-initial="detail"
    @elseif (! $staff && $continuation['canReport'] && request()->query('report') === '1') data-continuation-initial="report"
    @endif>
    <header class="inventory-heading">
        <div><h2 tabindex="-1">Issues</h2></div>
        @if ($continuation['canReport'])
            <button class="workspace-button" type="button" data-continuation-open="report">Report issue</button>
        @endif
    </header>
    <p class="inventory-notice inventory-success" role="status" data-continuation-success hidden></p>
    @include('projects.issue-flags')
    <section class="inventory-panel" aria-label="Issue history">
        @if ($records->isEmpty())
            <p class="inventory-empty">{{ $records->total() ? 'No issues on this page.' : 'No issues have been reported.' }}</p>
        @else
            <table class="inventory-table" aria-label="Issue history">
                <thead><tr>
                    @foreach (['Title', 'Category', 'Incident date', 'Severity', 'Status', 'Action'] as $heading)
                        <th scope="col">{{ $heading }}</th>
                    @endforeach
                </tr></thead>
                <tbody>
                    @foreach ($records as $row)
                        <tr>
                            <th scope="row">{{ $row->title }}</th>
                            <td><span class="inventory-mobile-label">Category</span>{{ Str::headline($row->category) }}</td>
                            <td><span class="inventory-mobile-label">Incident date</span>{{ $row->incident_on->format('M j, Y') }}</td>
                            <td><span class="inventory-mobile-label">Severity</span>{{ $row->loss_state ? 'Cycle review' : ($row->severity?->name ?? 'Awaiting assessment') }}</td>
                            <td><span class="inventory-mobile-label">Status</span><span class="inventory-badge" data-issue-status="{{ $row->status->value }}">{{ $row->loss_state ? Str::headline($row->loss_state) : $row->status->name }}</span></td>
                            <td><div class="inventory-actions"><a class="workspace-button workspace-button-secondary" data-issue-link="{{ $row->id }}" href="{{ route($showRoute, $issueParams + ['issue' => $row->id]) }}" aria-label="View details for {{ $row->title }}">View details</a></div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="inventory-table-footer">Showing {{ $records->firstItem() }}–{{ $records->lastItem() }} of {{ $records->total() }} issues</p>
        @endif
        <x-admin.record-pagination :records="$records" label="Issue history pages" />
    </section>

    @include('projects.continuation-drawer')
    @if ($continuation['canReport'])
        <template data-continuation-template="report" data-title="Report issue">
            @include('projects.continuation-form', ['mode' => 'report', 'label' => 'Submit issue'])
        </template>
    @endif
    @if ($issue)
        @include('projects.issue-details')
    @endif
</section>
