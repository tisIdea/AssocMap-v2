@php
    $workspace = str($showRoute)->before('.')->toString();
    $calendarRoute = $workspace.'.workspace.schedules';
    $calendarParams = ['project' => $project->id, 'type' => 'trainings'];
    $base = ['project' => $project, 'tab' => 'trainings'];
    $context = $base + $filters + ($rows->currentPage() > 1 ? ['page' => $rows->currentPage()] : []);
    $listUrl = route($showRoute, $context);
@endphp
@vite('resources/js/training-schedule.js')

<section class="project-training" aria-labelledby="project-training-title" data-training-list="{{ $listUrl }}">
    <header class="training-heading">
        <div>
            <h2 id="project-training-title" tabindex="-1">Training Schedules</h2>
            <p>{{ $staff ? 'Manage training sessions for this project.' : 'View scheduled and past training sessions for your project.' }}</p>
        </div>
        @if ($canCreate)
            <button class="workspace-button" type="button" data-training-open="training-create" disabled>
                <x-workspace-icon name="plus" /> Schedule Training
            </button>
        @elseif (! $write)
            <span class="training-badge"><x-icon name="eye" /> Read-only access</span>
        @endif
    </header>
    @if ($project->workflow_status === \App\Models\ProjectStatus::Suspended)
        <p class="training-notice">{{ \App\Services\Project\TrainingSchedule::SUSPENDED }} Existing sessions remain visible.</p>
    @elseif ($staff && ! $write && $project->workflow_status !== \App\Models\ProjectStatus::Completed)
        <p class="training-notice">Training changes are unavailable here. You can still view session details.</p>
    @endif
    <dl class="project-training-totals">
        @foreach ($summary as $label => $count)
            <div class="workspace-card" data-total="{{ $label }}">
                <dt>{{ $label }}<span> trainings</span></dt>
                <dd>{{ $count }}</dd>
                <x-icon name="calendar">
                    @if ($label === 'Past')<path d="m9 15 2 2 4-4" />
                    @elseif ($label === 'Cancelled')<path d="m10 13 4 4m0-4-4 4" />
                    @else<path d="M8 15h8m-3-3 3 3-3 3" />@endif
                </x-icon>
            </div>
        @endforeach
    </dl>
    <form class="workspace-card project-training-filters" action="{{ route($showRoute, $project) }}" method="GET" role="search" aria-label="Training sessions">
        <input type="hidden" name="tab" value="trainings">
        <label class="project-training-search"><x-icon name="search" />
            <input type="search" name="q" aria-label="Search training title" placeholder="Search training title…" maxlength="150" value="{{ $filters['q'] ?? '' }}">
        </label>
        <select name="status" aria-label="Training status">
            <option value="">All statuses</option>
            @foreach (\App\Http\Requests\ProjectTrainingListRequest::STATUSES as $status)
                <option @selected(($filters['status'] ?? null) === $status)>{{ $status }}</option>
            @endforeach
        </select>
        <label>From <input type="date" name="from" max="9999-12-31" value="{{ $filters['from'] ?? '' }}"></label>
        <label>To <input type="date" name="to" max="9999-12-31" value="{{ $filters['to'] ?? '' }}"></label>
        <div class="admin-record-actions text-sm col-span-full">
            <button class="workspace-button" type="submit">Apply filters</button>
            <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, $base) }}">Reset filters</a>
        </div>
    </form>
    <p role="status" data-training-loading hidden>Loading training sessions…</p>
    @if ($rows->isEmpty())
        <div class="workspace-card project-training-empty">
            <x-icon :name="$filters ? 'search' : 'calendar'" />
            <h3>{{ $filters ? 'No matching search results' : 'No training sessions scheduled' }}</h3>
            @if ($filters)
                <p>Try a different title, status or date range.</p>
                <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, $base) }}">Reset filters</a>
            @elseif ($canCreate)
                <p>Schedule a session at least seven calendar days in advance.</p>
                <button class="workspace-button" type="button" data-training-open="training-create" disabled>Schedule Training</button>
            @endif
        </div>
    @else
        <div class="workspace-card project-training-results">
            <table aria-label="Project training sessions">
                <thead><tr><th>Training title</th><th>Date &amp; time (PHT)</th><th>Venue</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <th scope="row">{{ $row->title }}</th>
                            <td><time datetime="{{ $row->activity_date }}">{{ \Carbon\CarbonImmutable::parse($row->activity_date, 'Asia/Manila')->format('M j, Y') }}</time>
                                @if ($row->scheduled_time) &middot; {{ \App\Services\Project\TrainingSchedule::start($row)->format('g:i A') }} PHT @endif
                            </td>
                            <td>{{ $row->location ?? 'Not recorded' }}</td>
                            <td><span class="training-badge" data-state="{{ $row->label }}">{{ $row->label }}</span></td>
                            <td><a class="workspace-button workspace-button-secondary project-training-link" data-training-id="{{ $row->id }}" aria-haspopup="dialog"
                                href="{{ route($showRoute, $context + ['training' => $row->id]) }}">View Details<span class="sr-only"> for {{ $row->title }}</span></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <footer>
                <span>Showing {{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ $rows->total() }} {{ Str::plural('training session', $rows->total()) }}</span>
                <x-admin.record-pagination :records="$rows" label="Training pages" />
            </footer>
        </div>
    @endif
    @if ($canCreate)
        @include('workspaces.training-create')
    @endif
    @if ($detail)
        @include('workspaces.training-detail')
    @endif
</section>
