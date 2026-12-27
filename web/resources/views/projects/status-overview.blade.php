@vite('resources/js/project-continuation.js')

<section class="project-inventory project-continuation workspace-card admin-record-panel" aria-labelledby="project-status-heading" data-continuation>
    <div class="inventory-heading">
        <div><h2 id="project-status-heading">Project status and BFAR graduation</h2></div>
        @if (isset($tabs['history']))
            <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, ['project' => $project, 'audit' => 1]) }}#project-audit">Project audit history</a>
        @endif
    </div>
    <p class="inventory-notice inventory-success" role="status" data-continuation-success hidden></p>
    <dl class="admin-record-facts continuation-facts">
        <div><dt>Current status</dt><dd><x-project-status :status="$project->workflow_status" /></dd></div>
        <div><dt>Self-funded share</dt><dd>{{ $continuation['eligibility']['self_funded_share_percent'] === null ? 'Unavailable' : $continuation['eligibility']['self_funded_share_percent'].'%' }}</dd></div>
        <div><dt>Automatic review eligibility</dt><dd>{{ $continuation['eligibility']['eligible_for_review'] ? 'Eligible for review' : 'Off' }}</dd></div>
    </dl>
    @include('projects.issue-flags')
    @php
        $review = $continuation['review'];
        $pending = $review['pending'] ?? null;
        $resumeAs = $review['resumeAs'] ?? null;
        $critical = $continuation['flags']['admin_review'];
    @endphp
    @if ($pending)
        <section class="inventory-notice inventory-info">
            <h3>{{ $pending->kind === 'suspend' ? 'Pending suspension endorsement' : 'Pending resumption request' }}</h3>
            <p>{{ $pending->requester->first_name }} {{ $pending->requester->last_name }} · {{ $pending->requested_at->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</p>
            <p class="continuation-audit-reason">{{ $pending->reason }}</p>
            <p>Project status stays unchanged until an Administrator acts.</p>
        </section>
    @endif
    @if ($resumeAs && $critical)
        <p class="inventory-notice inventory-warning">Resolve every Critical issue before resuming the project.</p>
    @endif
    @if ($continuation['blockers'])
        <section class="inventory-notice inventory-warning" aria-labelledby="completion-blockers">
            <h3 id="completion-blockers">Completion blockers</h3>
            <ul>
                @foreach ($continuation['blockers'] as $blocker)
                    <li>{{ $blocker }}</li>
                @endforeach
            </ul>
        </section>
    @endif
    @if ($continuation['actions'])
        <div class="inventory-actions">
            @foreach ($continuation['actions'] as $action)
                @php
                    $label = match ($action) {
                        'endorse' => 'Endorse suspension',
                        'request-resume' => 'Request resumption',
                        'withdraw' => 'Withdraw request',
                        'approve' => $resumeAs ? 'Approve resumption' : 'Approve suspension',
                        'decline' => 'Decline request',
                        default => ucfirst($action).' project'.($pending && $action !== 'complete' ? ' directly' : ''),
                    };
                    $blocked = ($action === 'complete' && $continuation['blockers'])
                        || ($critical && $resumeAs && in_array($action, ['approve', 'resume'], true));
                @endphp
                <button class="workspace-button workspace-button-secondary" type="button" data-continuation-open="{{ $action }}" @disabled($blocked)>{{ $label }}</button>
                <template data-continuation-template="{{ $action }}" data-title="{{ $label }}">
                    @include('projects.continuation-form', ['mode' => $action, 'label' => $label])
                </template>
            @endforeach
        </div>
    @endif
    @if ($review && $review['history']->isNotEmpty())
        <details id="status-history" @if (request()->has('status_page')) open @endif>
            <summary>Suspension and resumption requests</summary>
            @foreach ($review['history'] as $past)
                <article class="continuation-audit-entry">
                    <h4>{{ $past->kind === 'suspend' ? 'Suspension' : 'Resumption' }} · {{ $past->status === 'direct' ? 'Resolved by direct action' : ucfirst($past->status) }}</h4>
                    <p>Submitted by {{ $past->requester->first_name }} {{ $past->requester->last_name }} · {{ $past->requested_at->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</p>
                    <p class="continuation-audit-reason">{{ $past->reason }}</p>
                    <p>{{ $past->decider->first_name }} {{ $past->decider->last_name }} · {{ $past->decided_at->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</p>
                    <p class="continuation-audit-reason">{{ $past->decision_reason }}</p>
                    @if ($past->effective_on)<p>Effective {{ $past->effective_on->format('M j, Y') }}</p>@endif
                </article>
            @endforeach
            @if ($review['history']->previousPageUrl())<a class="admin-record-name" href="{{ $review['history']->previousPageUrl() }}#status-history">Newer requests</a>@endif
            @if ($review['history']->nextPageUrl())<a class="admin-record-name" href="{{ $review['history']->nextPageUrl() }}#status-history">Older requests</a>@endif
        </details>
    @endif
    @if ($continuation['audit'] !== null)
        <section class="inventory-panel" id="project-audit" aria-labelledby="project-audit-title">
            <div class="inventory-heading">
                <div><h3 id="project-audit-title">Project audit history</h3></div>
                <a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, $project) }}">Close audit history</a>
            </div>
            @forelse ($continuation['audit'] as $entry)
                <article class="continuation-audit-entry">
                    <h4>{{ Str::headline($entry['action']) }}</h4>
                    <p>{{ $entry['actor'] ?: 'Unavailable' }} · {{ Str::headline($entry['role']) }}</p>
                    <p>Effective {{ $entry['effective_on']?->format('M j, Y') ?? 'date unavailable' }} · Recorded {{ $entry['submitted_at']?->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</p>
                    @if ($entry['from'] && $entry['to'])
                        <p>{{ $entry['from'] }} → {{ $entry['to'] }}</p>
                    @endif
                    @if ($entry['graduated'])<p>BFAR graduation confirmed</p>@endif
                    @if ($entry['purpose'])<p>{{ $entry['purpose'] }}</p>@endif
                    @if ($entry['reason'])
                        <p class="continuation-audit-reason">{{ $entry['reason'] }}</p>
                    @endif
                </article>
            @empty
                <p class="inventory-empty">No audit entries on this page.</p>
            @endforelse
            <x-admin.record-pagination :records="$continuation['audit']->fragment('project-audit')" label="Project audit pages" />
        </section>
    @endif
    @include('projects.continuation-drawer')
</section>