<ol class="admin-establishment-progress" aria-label="Establishment progress" data-establishment-progress hidden>
    @foreach (['Association Details', 'Assign Field Officer', 'Initial Roster', 'Review & Approve'] as $step)
        <li data-progress-step="{{ $loop->iteration }}">
            <span aria-hidden="true">{{ $loop->iteration }}</span><span class="admin-establishment-step-label">{{ $step }}</span>
        </li>
    @endforeach
</ol>
