@php
    $rows = $records['rows'];
    $detail = $records['detail'];
    $today = now('Asia/Manila')->toDateString();
    $date = static fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('M j, Y') : null;
    $officerName = static fn ($officer) => trim($officer?->first_name.' '.$officer?->last_name) ?: 'Unavailable';
    $context = ['project' => $project, 'tab' => 'visits'] + $records['filters']
        + ($rows->currentPage() > 1 ? ['page' => $rows->currentPage()] : []);
@endphp

@vite('resources/js/project-visits.js')

<section class="project-inventory project-continuation project-visits" data-project-visits @if ($detail) data-visit-initial-detail @endif>
    <header class="inventory-heading">
        <div>
            <h2 tabindex="-1">Visit Reports</h2>
            <p>Review field observations, recommendations and follow-up dates for this project.</p>
        </div>
        @if ($canRecordVisit)
            <button type="button" class="workspace-button" data-visit-open="record">Record Visit</button>
        @endif
    </header>
    <p class="inventory-notice inventory-success" role="status" data-visit-success hidden>Visit recorded.</p>
    @if (! $project->acceptsMonitoring())
        <p class="inventory-notice inventory-info">Visit history is read-only for completed projects.</p>
    @endif

    <dl class="inventory-metrics" aria-label="Visit report summary">
        <div><dt>Total Visits</dt><dd>{{ $records['summary']->total }}</dd></div>
        <div><dt>Latest Visit Date</dt><dd>{{ $date($records['summary']->latest) ?? 'No visits recorded' }}</dd></div>
        <div><dt>Next Follow-up Date</dt><dd>{{ $date($records['summary']->next_follow_up) ?? 'No follow-up scheduled' }}</dd></div>
    </dl>

    <section class="inventory-panel" aria-labelledby="visit-history-heading">
        <header><h3 id="visit-history-heading">Visit history</h3></header>
        <form class="inventory-filters" method="get" action="{{ route($showRoute, $project) }}">
            <input type="hidden" name="tab" value="visits">
            <label>From <input type="date" name="visit_from" min="0001-01-01" max="9999-12-31" value="{{ old('visit_from', $records['filters']['visit_from'] ?? '') }}"></label>
            <label>To <input type="date" name="visit_to" min="0001-01-01" max="9999-12-31" value="{{ old('visit_to', $records['filters']['visit_to'] ?? '') }}"></label>
            <div class="admin-record-actions text-sm">
                <button type="submit" class="workspace-button">Filter dates</button>
                @if ($records['filters'])
                    <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, ['project' => $project, 'tab' => 'visits']) }}">Clear dates</a>
                @endif
            </div>
        </form>

        @if ($rows->isEmpty())
            <p class="inventory-empty">{{ $records['filters'] || $rows->total() ? 'No visit reports match this page.' : 'No visit reports have been recorded for this project.' }}</p>
        @else
            <table class="inventory-table" aria-labelledby="visit-history-heading">
                <thead><tr>
                    @foreach (['Visit Date', 'Field Officer', 'Observations', 'Recommendations', 'Follow-up Date', 'Actions'] as $column)
                        <th scope="col">{{ $column }}</th>
                    @endforeach
                </tr></thead>
                <tbody>
                    @foreach ($rows as $visit)
                        <tr>
                            <th scope="row">{{ $visit->visit_date->format('M j, Y') }}</th>
                            <td><span class="inventory-mobile-label">Field Officer</span>{{ $officerName($visit->fieldOfficer) }}</td>
                            <td><span class="inventory-mobile-label">Observations</span>{{ Str::limit(Str::squish($visit->observations), 95) }}</td>
                            <td><span class="inventory-mobile-label">Recommendations</span>{{ Str::limit(Str::squish($visit->recommendations), 95) }}</td>
                            <td><span class="inventory-mobile-label">Follow-up Date</span>{{ $visit->follow_up_date?->format('M j, Y') ?? 'Not scheduled' }}</td>
                            <td><div class="inventory-actions">
                                <a class="workspace-button workspace-button-secondary" data-visit-link="{{ $visit->id }}"
                                    href="{{ route($showRoute, $context + ['visit' => $visit->id]) }}"
                                    aria-label="View details for {{ $visit->visit_date->format('M j, Y') }} by {{ $officerName($visit->fieldOfficer) }}">View Details</a>
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="inventory-table-footer">Showing {{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ $rows->total() }} reports</p>
        @endif
        <x-admin.record-pagination :records="$rows" label="Visit report pages" />
    </section>

    @include('projects.continuation-drawer')

    @if ($detail)
        <template data-visit-template="detail" data-title="Visit report details">
            <div class="inventory-dialog-body">
                <dl class="admin-record-facts continuation-facts">
                    <div><dt>Project</dt><dd>{{ $project->project_name }}</dd></div>
                    <div><dt>Association</dt><dd>{{ $project->association->name }}</dd></div>
                    <div><dt>Field Officer</dt><dd>{{ $officerName($detail->fieldOfficer) }}</dd></div>
                    <div><dt>Visit date</dt><dd>{{ $detail->visit_date->format('M j, Y') }}</dd></div>
                    <div><dt>Follow-up date</dt><dd>{{ $detail->follow_up_date?->format('M j, Y') ?? 'No follow-up scheduled' }}</dd></div>
                    @if ($staff && $detail->submitted_at)
                        <div><dt>Submitted (Manila)</dt><dd>{{ $detail->submitted_at->copy()->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</dd></div>
                    @endif
                </dl>
                <section class="continuation-detail"><h3>Observations</h3><p>{{ $detail->observations }}</p></section>
                <section class="continuation-detail"><h3>Recommendations</h3><p>{{ $detail->recommendations }}</p></section>
            </div>
            <footer class="inventory-dialog-footer">
                <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, $context) }}" data-visit-detail-close>Back to visit history</a>
            </footer>
        </template>
    @endif

    @if ($canRecordVisit)
        @include('projects.visit-report-form')
    @endif
</section>
