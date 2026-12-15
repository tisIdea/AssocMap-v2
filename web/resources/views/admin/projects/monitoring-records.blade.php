@use('App\Services\StockingMaterial')

<section class="workspace-card admin-record-panel" id="monitoring-records" aria-labelledby="monitoring-records-heading">
    <div class="admin-record-panel-heading"><h2 id="monitoring-records-heading">Monitoring records</h2></div>
    <nav class="admin-record-tabs" aria-label="Monitoring records">
        @foreach (['visits' => 'Visits', 'deliveries' => 'Project Inputs', 'trainings' => 'Training', 'harvests' => 'Harvests', 'sales' => 'Sales', 'issues' => 'Issues'] as $key => $label)
            <a href="{{ route('admin.projects.show', ['project' => $project, 'records' => $key]) }}#monitoring-records"
                @if ($section === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($canRecord)
        @include('admin.projects.monitoring-entry')
    @endif

    <ul class="admin-record-list admin-monitoring-list" role="list">
        @forelse ($records as $record)
            <li class="admin-record-row">
                @switch($section)
                    @case('visits')
                        <div><strong>{{ $record->visit_type }} visit</strong><p class="admin-record-note">{{ $record->visit_date->format('M j, Y') }} · {{ $record->fieldOfficer?->first_name }} {{ $record->fieldOfficer?->last_name }}</p></div>
                        <dl class="admin-record-facts admin-monitoring-facts">
                            <div><dt>Observations</dt><dd>{{ $record->observations }}</dd></div>
                            <div><dt>Recommendations</dt><dd>{{ $record->recommendations }}</dd></div>
                            @if ($record->follow_up_date)<div><dt>Follow-up</dt><dd>{{ $record->follow_up_date->format('M j, Y') }}</dd></div>@endif
                        </dl>
                        @break
                    @case('deliveries')
                        <div>
                            <strong>{{ StockingMaterial::deliveryLabel($record->item) }}</strong>
                            @include('projects.input-progress')
                            @if ($selected !== null)
                                @include('projects.input-receipts', ['showProof' => true, 'canEditReceipts' => false])
                            @else
                                <a href="{{ route('admin.projects.show', ['project' => $project, 'records' => 'deliveries', 'activity' => $record->id]) }}#monitoring-records">View receipts</a>
                            @endif
                        </div>
                        @break
                    @case('trainings')
                        <div><strong>{{ $record->title }}</strong><p class="admin-record-note">{{ ucfirst($record->status) }}</p></div>
                        <dl class="admin-record-facts admin-monitoring-facts">
                            <div><dt>Scheduled training date</dt><dd>{{ $record->scheduled_on ?? '—' }}</dd></div>
                            <div><dt>Actual training date</dt><dd>{{ $record->held_on ?? '—' }}</dd></div>
                            <div><dt>Roster attendance</dt><dd>{{ $record->attendee_count }}</dd></div>
                        </dl>
                        @break
                    @case('harvests')
                        <div><strong>{{ $record->quantity }} {{ $record->unit }}</strong><p class="admin-record-note">{{ $record->harvest_date->format('M j, Y') }}</p></div>
                        <div>
                            @if ($record->remarks)<p class="admin-prewrap">{{ $record->remarks }}</p>@endif
                            @if ($canRecord)
                                <a href="{{ route('admin.projects.show', ['project' => $project, 'records' => 'sales', 'harvest' => $record->id]) }}#monitoring-records">Record a sale for this harvest</a>
                            @endif
                        </div>
                        @break
                    @case('sales')
                        <div><strong>₱{{ $record->gross_revenue }}</strong><p class="admin-record-note">{{ $record->sale_date->format('M j, Y') }}</p></div>
                        <dl class="admin-record-facts">
                            <div><dt>Quantity sold</dt><dd>{{ $record->quantity_sold }} {{ $record->harvest?->unit }}</dd></div>
                            <div><dt>Price per unit (PHP)</dt><dd>{{ $record->unit_price }}</dd></div>
                        </dl>
                        @break
                    @case('issues')
                        <div><x-admin.status :active="$record->resolved_at !== null">{{ $record->resolved_at ? 'Resolved' : 'Open issue' }}</x-admin.status>
                            <p class="admin-record-note">{{ Illuminate\Support\Carbon::parse($record->created_at)->timezone('Asia/Manila')->format('M j, Y') }}</p></div>
                        <dl class="admin-record-facts admin-monitoring-facts">
                            <div><dt>Issue</dt><dd>{{ $record->description }}</dd></div>
                            @if ($record->resolution)<div><dt>Resolution</dt><dd>{{ $record->resolution }}</dd></div>@endif
                        </dl>
                        @break
                @endswitch
            </li>
        @empty
            <li class="admin-record-empty">There are no {{ match ($section) { 'deliveries' => 'project input', 'trainings' => 'training', default => $section } }} records for this project.</li>
        @endforelse
    </ul>
    <x-admin.record-pagination :records="$records" label="Monitoring record pages" />
</section>
