<section class="workspace-card admin-record-panel min-w-0 break-words" aria-labelledby="project-records-{{ $type }}">
    <div class="admin-record-panel-heading"><h2 id="project-records-{{ $type }}">{{ $heading }}</h2></div>
    <ul class="admin-record-list" role="list">
        @forelse ($items as $item)
            <li @class(['border-b border-slate-200 py-3 last:border-b-0', 'workspace-linked-record' => $type === 'issues'])>
                @switch($type)
                    @case('inputs')
                        <h3>{{ $item['item'] }}</h3>
                        <p class="admin-record-note">{{ $item['voided'] ? 'Voided' : $item['balance']['receipt_status'] }}</p>
                        @unless ($item['voided'])
                            <dl class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                <div><dt class="admin-record-note">Approved</dt><dd class="m-0">{{ $item['approved_quantity'] !== null ? $item['approved_quantity'].' '.$item['unit'] : '—' }}</dd></div>
                                <div><dt class="admin-record-note">Received</dt><dd class="m-0">{{ $item['balance']['received'] }} {{ $item['unit'] }}</dd></div>
                                <div><dt class="admin-record-note">Available</dt><dd class="m-0">{{ $item['balance']['available'] }} {{ $item['unit'] }}</dd></div>
                            </dl>
                        @endunless
                        @break
                    @case('sites')
                        <h3>{{ $item->name }}</h3>
                        @if ($item->damaged)<p class="text-red-900">Site damaged</p>@endif
                        @if ($staff && $item->verified_on)<p>Verified {{ $item->verified_on->format('M j, Y') }}</p>@endif
                        @break
                    @case('units')
                        <h3>{{ $item->label }}</h3>
                        <p>{{ $item->site?->name }} · {{ ucfirst($item->status->value) }}</p>
                        @break
                    @case('production')
                        @php($cycle = $item['cycle'])
                        <h3>{{ $cycle->unit?->label ?? 'Production unit' }} · Cycle {{ $cycle->cycle_number }}</h3>
                        <p>{{ ucfirst($cycle->status->value) }} · Stocked {{ $cycle->started_on->format('M j, Y') }}</p>
                        @if ($cycle->status === \App\Models\ProductionCycleStatus::Growing)
                            <p class="admin-record-note">{{ $item['forecast']['schedule'] }}
                                @if ($item['forecast']['expected_harvest_on']) · {{ $item['forecast']['expected_harvest_on'] }} @endif
                                @if ($item['forecast']['expected_kg'] !== null) · {{ $item['forecast']['expected_kg'] }} kg estimated @endif
                            </p>
                        @endif
                        @break
                    @case('sales')
                        <h3>PHP {{ $item->gross_revenue }}</h3>
                        <p>{{ $item->sale_date->format('M j, Y') }} · {{ $item->quantity_sold }} kg sold</p>
                        @break
                    @case('expenses')
                        <h3>{{ Str::headline($item->category) }} · PHP {{ $item->amount }}</h3>
                        <p>{{ $item->incurred_on->format('M j, Y') }}</p>
                        @break
                    @case('issues')
                        <h3><a class="admin-record-name" href="{{ route($showRoute, ['project' => $project, 'tab' => 'issues', 'issue' => $item->id]) }}">{{ $item->title }}</a></h3>
                        <p>{{ ucfirst($item->status->value) }} · {{ Str::headline($item->category) }}
                            @if ($item->severity) · {{ ucfirst($item->severity->value) }} @endif
                        </p>
                        <p class="admin-record-note">Incident {{ $item->incident_on->format('M j, Y') }}</p>
                        @break
                    @case('history')
                        <h3>{{ Str::headline($item->action) }}</h3>
                        <p>{{ $item->effective_on?->format('M j, Y') ?? $item->submitted_at->timezone('Asia/Manila')->format('M j, Y') }}
                            @if ($item->actor) · {{ $item->actor->first_name }} {{ $item->actor->last_name }} @endif</p>
                        @break
                    @case('visits')
                        <h3>{{ $item->visit_date->format('M j, Y') }}</h3>
                        <p>{{ $item->observations }}</p>
                        <p>{{ $item->recommendations }}</p>
                        @break
                @endswitch
            </li>
        @empty
            <li class="admin-record-empty">{{ $empty }}</li>
        @endforelse
    </ul>
    <x-admin.record-pagination :records="$items" :label="$heading.' pages'" />
</section>
