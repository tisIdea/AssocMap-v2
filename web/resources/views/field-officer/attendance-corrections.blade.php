@extends('layouts.field-officer')
@section('title','Attendance corrections')
@section('content')
    <x-admin.page-header title="Attendance corrections" :description="$association->name" />
    <x-admin.feedback />
    <div class="grid gap-4">
        @forelse($requests as $item)
            <section class="workspace-card admin-record-panel break-words">
                <h2 class="font-bold">{{ $item->first_name }} {{ $item->last_name }} · {{ $item->title }}</h2>
                <p>{{ \Illuminate\Support\Carbon::parse($item->starts_at)->tz('Asia/Manila')->format('M j, Y g:i A') }} Manila</p>
                <p>{{ $item->previous_present?'Present to absent':'Absent to present' }} · {{ $item->substitute?'Acting Secretary':'Secretary' }}</p>
                <p>{{ $item->reason }}</p>
                @if($item->decision)<p>{{ ucfirst($item->decision) }} · {{ $item->decision_reason }}</p>@endif
                @if($item->reviewed_at)<p>Membership reviewed · {{ $item->review_note }}</p>@endif
                @if(!$item->decision || ($item->review_membership_id && !$item->reviewed_at))
                    <form method="post" class="admin-project-form" action="{{ route('field-officer.corrections.decide',[$association,$item->id]) }}">
                        @csrf
                        @if($item->decision)
                            <a class="underline" href="{{ route('membership-applications.review',$item->application_id) }}">Review accepted membership and recalculated attendance</a>
                            <p>The membership remains in effect. Document the review and any follow-up.</p>
                        @endif
                        <label>Review notes<textarea required name="reason" maxlength="500" class="block w-full rounded-lg border p-2"></textarea></label>
                        <div class="flex flex-wrap gap-3">
                            @if($item->decision)
                                <button class="workspace-button" name="decision" value="reviewed">Record membership review</button>
                            @else
                                <button class="workspace-button" name="decision" value="approved">Approve correction</button>
                                <button class="workspace-button workspace-button-secondary" name="decision" value="declined">Decline correction</button>
                            @endif
                        </div>
                    </form>
                @endif
            </section>
        @empty
            <p>No corrections have been requested.</p>
        @endforelse
        {{ $requests->links() }}
    </div>
@endsection
