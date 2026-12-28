@extends(match ($user->staff_role) {
    'system_admin' => 'layouts.admin',
    'field_officer' => 'layouts.field-officer',
    default => 'layouts.member',
})
@section('title', 'My login history')
@section('content')
    <section class="workspace-card admin-record-panel">
        <h1>My login history</h1>
        <p>Successful sign-ins recorded for your account appear here.</p>
        <a href="{{ route('account.security') }}">Back to account security</a>
        @forelse ($entries as $entry)
            <p>{{ \Illuminate\Support\Carbon::parse($entry->occurred_at, 'UTC')->timezone('Asia/Manila')->format('d M Y, g:i:s A') }} — {{ ucfirst($entry->outcome) }}</p>
        @empty
            <p>No sign-ins have been recorded yet.</p>
        @endforelse
        {{ $entries->links() }}
    </section>
@endsection
