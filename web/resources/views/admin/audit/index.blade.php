@extends('layouts.admin')

@section('title', 'Audit Log')

@push('styles')
    @vite('resources/css/admin/audit.css')
@endpush
@push('scripts')
    @vite('resources/js/audit-panel.js')
@endpush

@section('content')
    @php
        // Navigation changes keep the cutoff; only Refresh starts a new view.
        $categories = \App\Services\AuditLogQuery::CATEGORIES;
        $outcomes = \App\Services\AuditLogQuery::OUTCOMES;
        $scope = array_filter(\Illuminate\Support\Arr::except($filters, ['cursor']), fn ($value) => $value !== null && $value !== '');
        $anchor = \Illuminate\Support\Arr::only($scope, ['anchor_at', 'anchor_id']);
        $reset = route('admin.audit-logs.index', $anchor + \Illuminate\Support\Arr::only($scope, ['category']));
        $chips = [
            'search' => ['Search', $scope['search'] ?? ''],
            'from' => ['From', $scope['from'] ?? ''],
            'to' => ['To', $scope['to'] ?? ''],
            'actor_id' => ['User', $users[$scope['actor_id'] ?? ''] ?? 'Selected user'],
            'event' => ['Action', isset($scope['event']) ? \App\Services\AuditLogQuery::actionLabel($scope['event']) : ''],
            'outcome' => ['Outcome', $outcomes[$scope['outcome'] ?? ''] ?? ''],
        ];
        $filtered = count($scope) > count($anchor);
    @endphp
    <div class="audit-page">
        <header class="audit-page-heading">
            <div>
                <h1>Audit Log</h1>
                <p>Review administrative, account, association, project and operational activity.</p>
            </div>
            {{-- Both exports keep the tab and cutoff while dropping the page cursor. --}}
            <div class="audit-export-actions">
                <a class="workspace-button audit-export" href="{{ route('admin.audit-logs.export', $scope) }}" data-audit-csv-open>Export CSV</a>
                <a class="workspace-button audit-export" href="{{ route('admin.audit-logs.export.print', $scope) }}" data-audit-pdf-open>Export PDF</a>
            </div>
        </header>
        <p class="audit-note">Earlier project and account history is not yet included. Late entries may appear while paging. <a href="{{ route('admin.audit-logs.index', \Illuminate\Support\Arr::except($scope, ['anchor_at', 'anchor_id'])) }}">Refresh activity</a></p>
        @if ($errors->any())
            <ul role="alert" class="audit-errors">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        @endif
        <nav aria-label="Audit categories" class="audit-tabs">
            @foreach ($categories as $value => $label)
                @php
                    $tabFilters = \Illuminate\Support\Arr::except($scope, ['category']);
                    // Keep compatible actions when changing tabs and clear ones from another category.
                    if ($value !== '' && isset($tabFilters['event']) && !in_array($tabFilters['event'], \App\Services\AuditRecorder::eventKeys($value), true)) {
                        unset($tabFilters['event']);
                    }
                @endphp
                <a class="audit-tab" href="{{ route('admin.audit-logs.index', $tabFilters + ($value === '' ? [] : ['category' => $value])) }}" @if (($scope['category'] ?? '') === $value) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="audit-workspace">
            <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="audit-filters" aria-label="Audit log filters">
                @foreach ($anchor + \Illuminate\Support\Arr::only($scope, ['category']) as $key => $value)
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endforeach
                <div class="audit-filter-fields">
                    <label>Search<input type="search" name="search" value="{{ $scope['search'] ?? '' }}" maxlength="100" placeholder="Record, user or action"></label>
                    <label>From<input type="date" name="from" value="{{ $scope['from'] ?? '' }}"></label>
                    <label>To<input type="date" name="to" value="{{ $scope['to'] ?? '' }}"></label>
                    <label>User<select name="actor_id">
                        <option value="">All users</option>
                        @if (isset($scope['actor_id']) && !isset($users[$scope['actor_id']]))<option value="{{ $scope['actor_id'] }}" selected>Selected user</option>@endif
                        @foreach ($users as $key => $label)<option value="{{ $key }}" @selected((string) $key === ($scope['actor_id'] ?? ''))>{{ $label }}</option>@endforeach
                    </select></label>
                    <label>Action<select name="event">
                        <option value="">All actions</option>
                        @if (empty($scope['category']) && isset($scope['event']) && !isset($actions[$scope['event']]))<option value="{{ $scope['event'] }}" selected>{{ $chips['event'][1] }}</option>@endif
                        @foreach ($actions as $key => $label)<option value="{{ $key }}" @selected($key === ($scope['event'] ?? ''))>{{ $label }}</option>@endforeach
                    </select></label>
                    <label>Outcome<select name="outcome">
                        <option value="">All outcomes</option>
                        @foreach ($outcomes as $key => $label)<option value="{{ $key }}" @selected($key === ($scope['outcome'] ?? ''))>{{ $label }}</option>@endforeach
                    </select></label>
                    <button class="audit-control audit-apply" type="submit">Apply</button>
                    <a class="audit-control" href="{{ $reset }}">Reset</a>
                </div>
                <div class="audit-chips">
                    <span>Active filters</span>
                    <span class="audit-chip">{{ $categories[$scope['category'] ?? ''] }}</span>
                    @foreach ($chips as $key => [$label, $value])
                        @if (isset($scope[$key]))
                            <a class="audit-chip" aria-label="Remove {{ $label }} filter" href="{{ route('admin.audit-logs.index', \Illuminate\Support\Arr::except($scope, [$key])) }}">{{ $label }}: {{ $value }} <span aria-hidden="true">×</span></a>
                        @endif
                    @endforeach
                </div>
            </form>
            <section class="audit-results" aria-label="Audit activity">
                @if ($entries->isEmpty())
                    <div class="audit-empty">
                        <h2>{{ $filtered ? 'No audit entries match your filters' : 'No audit entries yet' }}</h2>
                        <p>{{ $filtered ? 'Try widening the date range or clearing filters.' : 'Recorded activity will appear here as it happens.' }}</p>
                        @if ($filtered)<a class="audit-control" href="{{ route('admin.audit-logs.index', $anchor) }}">Reset filters</a>@endif
                    </div>
                @else
                    <div class="audit-table-scroll">
                        <table class="audit-table">
                            <thead><tr>
                                <th scope="col">Date &amp; time (PHT)</th><th scope="col">User &amp; role</th>
                                <th scope="col">Action</th><th scope="col">Affected record</th>
                                <th scope="col">Outcome</th><th scope="col">Details</th>
                            </tr></thead>
                            <tbody>
                                @foreach ($entries as $entry)
                                    @php($row = $rows[$entry->id])
                                    <tr>
                                        <td><time datetime="{{ $row['datetime'] }}">{{ $row['time'] }}</time></td>
                                        <td><strong>{{ $row['user'] }}</strong><small>{{ $row['role'] }}</small></td>
                                        <td><span @class(['audit-badge', 'audit-action', 'is-'.$entry->category])>{{ $row['action'] }}</span></td>
                                        <td>{{ $row['record'] }}</td>
                                        <td><span @class(['audit-badge', 'is-'.$entry->outcome])>{{ $row['outcome'] }}</span></td>
                                        <td><a class="audit-control" data-audit-detail href="{{ route('admin.audit-logs.show', ['id' => $entry->id] + $filters) }}">View details</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <footer class="audit-footer">
                    <span>{{ $start ? 'Showing '.number_format($start).'–'.number_format($start + $entries->count() - 1).' of '.number_format($total).' entries' : number_format($total).' entries' }}</span>
                    <nav aria-label="Audit log pages">
                        @if ($entries->previousPageUrl())<a class="audit-control" href="{{ $entries->previousPageUrl() }}" rel="prev">Previous</a>@else<button class="audit-control" disabled>Previous</button>@endif
                        @if ($start)<span>Page {{ intdiv($start - 1, $entries->perPage()) + 1 }} of {{ (int) ceil($total / $entries->perPage()) }}</span>@endif
                        @if ($entries->nextPageUrl())<a class="audit-control" href="{{ $entries->nextPageUrl() }}" rel="next">Next</a>@else<button class="audit-control" disabled>Next</button>@endif
                    </nav>
                </footer>
            </section>
        </div>
    </div>
    {{-- Export settings stay in AssocMap and retain the list's filter scope. --}}
    <dialog class="audit-pdf-dialog" aria-labelledby="audit-pdf-title" data-audit-pdf-dialog>
        <header class="audit-pdf-header">
            <div><h2 id="audit-pdf-title">Export audit log as PDF</h2><p data-pdf-description>Choose the page layout for the currently filtered activity.</p></div>
            <button class="audit-control" type="button" data-pdf-close aria-label="Close PDF export">×</button>
        </header>
        <form class="audit-pdf-layout" data-pdf-form>
            <div class="audit-pdf-options">
                {{-- Both export formats can refine the current tab's filters. --}}
                <fieldset data-export-filters>
                    <legend>Export filters</legend>
                </fieldset>
                <fieldset data-pdf-settings>
                    <legend>Page layout</legend>
                <label for="audit-pdf-orientation">Orientation</label>
                <select id="audit-pdf-orientation" name="orientation"><option value="landscape">Landscape</option><option value="portrait">Portrait</option></select>
                <label for="audit-pdf-paper">Paper size</label>
                <select id="audit-pdf-paper" name="paper"><option value="a4">A4</option><option value="letter">Letter</option></select>
                <label for="audit-pdf-margin">Margins</label>
                <select id="audit-pdf-margin" name="margin"><option value="standard">Standard</option><option value="narrow">Narrow</option></select>
                <label class="audit-pdf-checkbox"><input name="page_numbers" type="checkbox" checked> Page numbers</label>
                </fieldset>
                <p class="audit-pdf-status" role="status" data-pdf-status></p>
                <button type="submit" class="workspace-button" disabled>Download PDF</button>
            </div>
            <section class="audit-pdf-stage" aria-label="Report preview">
                <p data-pdf-preview-label>Layout preview</p>
                <div class="audit-print audit-pdf-preview" data-pdf-preview></div>
            </section>
        </form>
    </dialog>
    {{-- Native modal keeps keyboard focus within the selected audit event. --}}
    <dialog class="audit-dialog" aria-label="Audit details">
        <header>
            <button type="button" data-step="-1">‹ Previous</button>
            <button type="button" data-step="1">Next ›</button>
            <button type="button" data-audit-close aria-label="Close audit details" autofocus>×</button>
        </header>
        <div data-audit-content aria-live="polite" aria-atomic="true"></div>
    </dialog>
@endsection
