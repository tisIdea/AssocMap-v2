<template data-continuation-template="detail" data-title="{{ $issue['title'] }}">
    <div class="inventory-dialog-body">
        <dl class="admin-record-facts continuation-facts">
            <div><dt>Status</dt><dd><span class="inventory-badge" data-issue-status="{{ $issue['status']->value }}">{{ isset($issue['loss_state']) ? Str::headline($issue['loss_state']) : $issue['status']->name }}</span></dd></div>
            <div><dt>Category</dt><dd>{{ Str::headline($issue['category']) }}</dd></div>
            <div><dt>Incident date</dt><dd>{{ $issue['incident_on']->format('M j, Y') }}</dd></div>
            @if (isset($issue['loss_state']))
                <div><dt>Loss review</dt><dd><a class="workspace-button workspace-button-secondary" href="{{ route($showRoute, ['project' => $project, 'tab' => 'production', 'cycle' => $issue['cycle_id'], 'harvest_view' => 'harvests']) }}#cycle-harvests">{{ Str::headline($issue['loss_state']) }} · View cycle</a></dd></div>
            @else
                <div><dt>Severity</dt><dd>{{ $issue['severity']?->name ?? 'Awaiting assessment' }}</dd></div>
            @endif
            <div><dt>Reported by</dt><dd>{{ $issue['reporter'] ?: 'Unavailable' }}</dd></div>
            @if ($issue['resolved_on'])
                <div><dt>Resolved on</dt><dd>{{ $issue['resolved_on']->format('M j, Y') }}</dd></div>
            @endif
        </dl>
        @foreach (['description' => 'Description', 'corrective_action' => 'Corrective action', 'follow_up' => 'Follow-up', 'resolution' => 'Resolution'] as $key => $label)
            @if (filled($issue[$key]))
                <section class="continuation-detail">
                    <h3>{{ $label }}</h3>
                    <p>{{ $issue[$key] }}</p>
                </section>
            @endif
        @endforeach
        @if ($issue['references'])
            <section class="continuation-detail">
                <h3>Related records</h3>
                <ul>
                    @foreach ($issue['references'] as $reference)
                        <li>{{ $reference }}</li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if ($issue['photos']->isNotEmpty())
            <section class="continuation-detail">
                <h3>Private photos</h3>
                <ul class="continuation-downloads">
                    @foreach ($issue['photos'] as $photo)
                        <li><a class="workspace-button workspace-button-secondary" href="{{ route('projects.issues.evidence', [$project, $issue['id'], $photo->id]) }}">Download photo {{ $loop->iteration }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
    <footer class="inventory-dialog-footer">
        <button class="workspace-button workspace-button-secondary" type="button" data-continuation-close>Back to project issues</button>
        @if ($canAssess)
            <button class="workspace-button workspace-button-secondary" type="button" data-continuation-open="assess">{{ $issue['severity'] ? 'Update assessment' : 'Assess issue' }}</button>
        @endif
        @if ($canResolve)
            <button class="workspace-button" type="button" data-continuation-open="resolve">Resolve issue</button>
        @endif
    </footer>
</template>
@if ($canAssess)
    <template data-continuation-template="assess" data-title="Assess issue">
        @include('projects.continuation-form', ['mode' => 'assess', 'label' => 'Save assessment'])
    </template>
@endif
@if ($canResolve)
    <template data-continuation-template="resolve" data-title="Resolve issue">
        @include('projects.continuation-form', ['mode' => 'resolve', 'label' => 'Resolve issue'])
    </template>
@endif
