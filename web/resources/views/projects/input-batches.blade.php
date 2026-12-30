@extends(match ($role) { 'system_admin' => 'layouts.admin', 'field_officer' => 'layouts.field-officer', default => 'layouts.member' })
@section('title', 'Project Inputs')

@section('content')
    <h1>Project Inputs</h1>
    <p>{{ $project->project_name }}</p>
    <x-admin.feedback />
    <nav class="workspace-card workspace-tabs" aria-label="Project workspace">
        <a href="{{ route('projects.site-readiness', $project) }}">Site Progress</a>
        <a href="{{ route('projects.production', $project) }}">Production monitoring</a>
        @if ($role === 'field_officer')
            <a href="{{ route('field-officer.projects.show', $project) }}">Project overview</a>
            <a href="{{ route('field-officer.projects.schedule', $project) }}">Individual delivery records</a>
        @elseif ($role === 'system_admin')
            <a href="{{ route('admin.projects.show', $project) }}">Project overview</a>
        @endif
    </nav>

    @php($canReceive = $role !== 'system_admin' && $project->acceptsMonitoring())
    @php($canSchedule = $role === 'field_officer' && $project->acceptsMonitoring())
    @if (! $selected)
        <section class="workspace-card admin-record-panel">
            <h2>Approved inputs</h2>
            @if ($approved->isEmpty())
                <p>No approved inputs were entered.</p>
            @else
                <form class="admin-project-form" method="POST" action="{{ route('projects.inputs.schedule', $project) }}">
                    @csrf
                    <input type="hidden" name="batch_key" value="{{ old('batch_key', (string) Illuminate\Support\Str::uuid()) }}">
                    <p>Enter a quantity for each item in this batch. Schedule live inputs separately from installation materials.</p>
                    @foreach ($approved as $input)
                        @php($remaining = \Brick\Math\BigDecimal::of($input->quantity)->minus(\Brick\Math\BigDecimal::of($input->allocated_quantity)->toScale(2, \Brick\Math\RoundingMode::HalfUp)))
                        <div>
                            <p>{{ $input->item }} · {{ $input->quantity }} {{ $input->unit }}
                                @if ($input->scheduled_on === null)
                                    · {{ match (true) {
                                        $input->allocated_quantity == 0 => 'Unscheduled',
                                        $remaining->isZero() => 'Scheduled in batches',
                                        default => $remaining.' unscheduled',
                                    } }}
                                @else
                                    · Individually scheduled
                                @endif
                            </p>
                            @if ($canSchedule && $input->scheduled_on === null && $input->status === 'scheduled' && $remaining->isPositive())
                                <x-admin.project-field :name="'quantities['.$input->id.']'" :id="'schedule-quantity-'.$input->id"
                                    :label="'Schedule quantity for '.$input->item" type="number" min="0.01" step="0.01"
                                    :max="(string) $remaining" :value="old('quantities.'.$input->id)" />
                            @endif
                        </div>
                    @endforeach
                    @if ($canSchedule && $approved->contains(fn ($input) => $input->scheduled_on === null && $input->status === 'scheduled' && $input->allocated_quantity < $input->quantity))
                        <x-admin.project-field name="scheduled_on" label="Agreed delivery date" type="date" required />
                        <x-admin.project-field name="site_id" label="Ready receiving site for live inputs" type="select">
                            <option value="">No receiving site selected</option>
                            @foreach ($readySites as $site)
                                <option value="{{ $site->id }}" @selected(old('site_id') == $site->id)>{{ $site->name }}</option>
                            @endforeach
                        </x-admin.project-field>
                        <button class="workspace-button">Schedule batch</button>
                    @endif
                </form>
            @endif
        </section>
        <section class="workspace-card admin-record-panel">
            <h2>Delivery batches</h2>
            @forelse ($batches as $batch)
                <p><a href="{{ route('projects.inputs', ['project' => $project, 'batch' => $batch->id]) }}">Batch {{ $batch->id }} · {{ $batch->scheduled_on }}</a>
                    @if ($batch->deferred_reason) · Deferred @endif
                </p>
            @empty
                <p>No delivery batches scheduled.</p>
            @endforelse
            <x-admin.record-pagination :records="$batches" label="Delivery batches" />
        </section>
    @else
        <p><a href="{{ route('projects.inputs', $project) }}">Back to delivery batches</a></p>
        <section class="workspace-card admin-record-panel">
            <h2>Batch {{ $selected->id }} · {{ $selected->scheduled_on }}</h2>
            @if ($selected->deferred_reason)
                <p>Deferred. {{ $selected->deferred_reason }}</p>
                @if ($canSchedule)
                    <form class="admin-project-form" method="POST" action="{{ route('projects.inputs.resume', [$project, $selected->id]) }}">
                        @csrf
                        @method('PATCH')
                        <x-admin.project-field name="scheduled_on" label="New agreed delivery date" type="date" :value="$selected->scheduled_on" required />
                        <button class="workspace-button">Resume delivery</button>
                    </form>
                @endif
            @endif
            <ul>
                @foreach ($lines as $line)
                    <li>{{ $line->item }} · {{ $line->quantity }} {{ $line->unit }} scheduled ·
                        {{ \Brick\Math\BigDecimal::of($line->received_quantity)->toScale(2, \Brick\Math\RoundingMode::HalfUp) }} received ·
                        {{ \Brick\Math\BigDecimal::of($line->quantity)->minus(\Brick\Math\BigDecimal::of($line->received_quantity)->toScale(2, \Brick\Math\RoundingMode::HalfUp)) }} pending</li>
                @endforeach
            </ul>
        </section>

        @if ($canReceive && ! $selected->deferred_reason && $lines->contains(fn ($line) => $line->quantity > $line->received_quantity))
            <section class="workspace-card admin-record-panel">
                <h2>Record a receipt</h2>
                <form class="admin-project-form" method="POST" action="{{ route('projects.inputs.record', [$project, $selected->id]) }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="receipt_key" value="{{ old('receipt_key', (string) Illuminate\Support\Str::uuid()) }}">
                    <x-admin.project-field name="receiver_name" label="Received by" maxlength="150" required />
                    <x-admin.project-field name="delivered_on" label="Actual delivery date" type="date" :max="now('Asia/Manila')->toDateString()" required />
                    <p>Enter both quantities for each item that arrived. Use zero accepted if all arrived units were rejected.</p>
                    @foreach ($lines as $line)
                        @if ($line->quantity > $line->received_quantity)
                            <fieldset class="admin-form-section">
                                <legend>{{ $line->item }} ({{ $line->unit }})</legend>
                                <x-admin.project-field :name="'lines['.$line->id.'][arrived]'" :id="'arrived-'.$line->id" label="Quantity arrived"
                                    type="number" min="0.01" step="0.01" :value="old('lines.'.$line->id.'.arrived')" />
                                <x-admin.project-field :name="'lines['.$line->id.'][accepted]'" :id="'accepted-'.$line->id" label="Quantity accepted"
                                    type="number" min="0" step="0.01" :value="old('lines.'.$line->id.'.accepted')" />
                            </fieldset>
                        @endif
                    @endforeach
                    <label for="batch-photos">Proof photos (up to five)</label>
                    <input id="batch-photos" type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp">
                    <button class="workspace-button">Record receipt</button>
                </form>
            </section>
        @endif
        <section class="workspace-card admin-record-panel">
            <h2>Receipts</h2>
            @forelse ($receipts as $receipt)
                <article>
                    <h3>Receipt {{ $receipt->id }} · {{ $receipt->confirmed_at ? 'Confirmed' : 'For confirmation' }}</h3>
                    <p>{{ $receipt->receiver_name }} · {{ $receipt->delivered_on }}</p>
                    <ul>
                        @foreach ($receiptLines->get($receipt->id, []) as $line)
                            <li>{{ $line->item }} · {{ $line->arrived_quantity }} {{ $line->unit }} arrived · {{ $line->accepted_quantity }} accepted</li>
                        @endforeach
                    </ul>
                    @foreach ($photos->get($receipt->id, []) as $photo)
                        <a href="{{ route('projects.inputs.photo', [$project, $selected->id, $receipt->id, $photo->position]) }}">Proof photo {{ $photo->position }}</a>
                    @endforeach
                    @if ($canReceive && ! $receipt->confirmed_at && ! $selected->deferred_reason)
                        <form method="POST" action="{{ route('projects.inputs.confirm', [$project, $selected->id, $receipt->id]) }}">
                            @csrf
                            @method('PATCH')
                            <button class="workspace-button">Confirm receipt</button>
                        </form>
                    @endif
                </article>
            @empty
                <p>No receipts recorded for this batch.</p>
            @endforelse
            <x-admin.record-pagination :records="$receipts" label="Batch receipts" />
        </section>
    @endif
@endsection
