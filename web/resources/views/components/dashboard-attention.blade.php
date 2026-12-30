@props(['attention', 'pendingCount', 'attentionPages', 'fieldOfficer' => false])

<section class="workspace-card" aria-labelledby="field-attention" id="needs-attention" tabindex="-1">
    <header class="field-dashboard-panel-heading">
        <h2 id="field-attention">Needs Attention</h2>
        <x-admin.status class="field-dashboard-amber">{{ $pendingCount }} {{ Str::plural('item', $pendingCount) }}</x-admin.status>
        @if ($fieldOfficer && $attentionPages)
            <a class="workspace-button workspace-button-secondary field-dashboard-panel-link" href="{{ route('field-officer.index') }}#needs-attention">Show top three</a>
        @elseif ($fieldOfficer && $pendingCount > 3)
            <a class="workspace-button workspace-button-secondary field-dashboard-panel-link" href="{{ route('field-officer.index', ['attention' => 'all']) }}#needs-attention">View All</a>
        @endif
    </header>
    @if ($attention->isNotEmpty())
        <x-admin.record-table label="Needs attention" class="field-dashboard-table field-dashboard-attention">
            <thead role="rowgroup">
                <tr role="row"><th scope="col" role="columnheader">Task</th><th scope="col" role="columnheader">Details</th><th scope="col" role="columnheader">Status</th><th scope="col" role="columnheader">Action</th></tr>
            </thead>
            <tbody role="rowgroup">
                @foreach ($attention as $item)
                    <tr role="row">
                        <th scope="row" role="rowheader">{{ $item['task'] }}</th>
                        <td role="cell" class="field-dashboard-detail">{{ $item['detail'] }}</td>
                        <td role="cell" class="field-dashboard-attention-status">
                            <x-admin.status :class="$item['status'] === 'For Review' ? 'field-dashboard-blue' : 'field-dashboard-amber'">{{ $item['status'] }}</x-admin.status>
                        </td>
                        <td role="cell" class="field-dashboard-row-action">
                            <a class="workspace-button {{ $loop->first ? '' : 'workspace-button-secondary' }}" href="{{ $item['url'] }}"
                                aria-label="{{ $item['action'] }} {{ $item['task'] }} for {{ $item['detail'] }}">{{ $item['action'] }}</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-admin.record-table>
        @if ($attentionPages)
            <x-admin.record-pagination :records="$attentionPages->fragment('needs-attention')" label="Attention pages" />
        @endif
    @else
        <p class="admin-record-empty">Nothing needs attention.</p>
    @endif
</section>
