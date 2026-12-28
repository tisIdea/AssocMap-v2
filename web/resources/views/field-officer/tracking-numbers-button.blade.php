@if ($applicant->tracking_number)
    <form method="post" action="{{ route('membership-applications.tracking-numbers', $applicant->id) }}">
        @csrf
        <button type="submit" class="workspace-button w-full"
                aria-label="View tracking numbers for {{ $applicant->full_name }}">View tracking numbers</button>
    </form>
@endif
