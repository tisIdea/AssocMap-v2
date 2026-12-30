@extends('layouts.member')

@section('title', 'Activity record')
@section('workspace-current-route', 'member.workspace.schedules')

@section('content')
    <p><a class="workspace-button workspace-button-secondary" href="{{ route('member.workspace.schedules') }}">Back to Schedules</a></p>
    @isset($project)
        <h1>{{ $project->project_name }}</h1>
    @endisset
    <x-admin.feedback />
    <section class="workspace-card admin-record-panel">
        @isset($input)
            <h2>{{ App\Services\StockingMaterial::deliveryLabel($input->item) }}</h2>
            @include('projects.input-progress', ['record' => $input])
            @include('projects.input-receipts', ['canEditReceipts' => false])
            @if ($canViewBatch)
                <p><a class="workspace-button workspace-button-secondary" href="{{ route('projects.inputs', ['project' => $project, 'batch' => $input->input_batch_id]) }}">Open delivery batch</a></p>
            @endif
            @if ($pendingReceiptCount > 0)
                <p>{{ $pendingReceiptCount }} {{ Str::plural('submission', $pendingReceiptCount) }} awaiting Field Officer confirmation.</p>
            @endif
            @if ($canSubmitReceipt)
                <form method="POST" action="{{ route('member.projects.receipts.submit', [$project, $input->id]) }}" enctype="multipart/form-data" class="admin-project-form">
                    @csrf
                    <input type="hidden" name="receipt_key" value="{{ old('receipt_key', (string) Str::uuid()) }}">
                    <x-admin.project-field name="receiver_name" label="Receiver’s name" maxlength="150" required />
                    <label for="receipt-photos">Proof photos (optional)</label>
                    <input id="receipt-photos" name="photos[]" type="file" multiple accept="image/jpeg,image/png,image/webp" aria-describedby="receipt-photo-limit">
                    <p id="receipt-photo-limit">Up to five photos, 5 MB each.</p>
                    <button class="workspace-button">Submit for confirmation</button>
                </form>
            @endif
        @endisset
        @isset($training)
            <h2>{{ $training->title }}</h2>
            <dl class="admin-record-facts">
                <div><dt>Scheduled training date</dt><dd>{{ $training->scheduled_on ?? '—' }}</dd></div>
                <div><dt>Actual training date</dt><dd>{{ $training->held_on ?? '—' }}</dd></div>
                <div><dt>Status</dt><dd>{{ \App\Services\ProjectTrainingRecords::label($training->status, $training->activity_date) }}</dd></div>
                @if ($training->scheduled_time)<div><dt>Time (PHT)</dt><dd>{{ substr($training->scheduled_time, 0, 5) }}</dd></div>@endif
                @if ($training->description)<div><dt>Objectives</dt><dd>{{ $training->description }}</dd></div>@endif
                @if ($training->location)<div><dt>Location</dt><dd>{{ $training->location }}</dd></div>@endif
            </dl>
            @if ($canRecordAttendance)
                <a class="workspace-button workspace-button-secondary" href="{{ route('member.training-attendance', ['project' => $project, 'training' => $training->id]) }}">Training attendance</a>
            @endif
        @endisset
        @isset($meeting)
            <h1>{{ $meeting->title }}</h1>
            <p>{{ $association->name }}</p>
            <p>{{ Illuminate\Support\Carbon::parse($meeting->starts_at, 'UTC')->tz('Asia/Manila')->format('M j, Y, g:i A') }}</p>
            <p>{{ \App\Services\AssociationMeetings::statusLabel($meeting->status, $meeting->starts_at) }}</p>
            @if ($meeting->location)<p>{{ $meeting->location }}</p>@endif
            @if ($canManageMeeting)
                <a class="workspace-button workspace-button-secondary" href="{{ route('member.meetings', ['association' => $association, 'meeting' => $meeting->id]) }}">Manage meeting</a>
            @endif
        @endisset
    </section>
@endsection
