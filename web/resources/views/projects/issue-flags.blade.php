@php
    $flags = $continuation['flags'];
    $issueParams ??= ['project' => $project, 'tab' => 'issues'];
@endphp
@if ($flags['unresolved'] || $flags['admin_review'] || $flags['damage_issue_ids'] || $flags['loss_issue_ids'])
    <div class="continuation-flags" aria-label="Project issue flags">
        @if ($flags['unresolved'])
            <a class="inventory-badge" data-issue-status="open" href="{{ route($showRoute, $issueParams) }}">Unresolved issues</a>
        @endif
        @if ($flags['admin_review'])
            <span class="inventory-badge" data-issue-status="critical">Critical issue · Admin review</span>
        @endif
        @foreach (['damage_issue_ids' => 'Site damaged', 'loss_issue_ids' => 'Loss reported'] as $key => $flag)
            @foreach ($flags[$key] as $id)
                <a class="inventory-badge" data-issue-status="open" href="{{ route($showRoute, $issueParams + ['issue' => $id]) }}">{{ $flag }}{{ count($flags[$key]) > 1 ? ' '.$loop->iteration : '' }} · View issue</a>
            @endforeach
        @endforeach
    </div>
@endif