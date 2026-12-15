<h3>Receipts</h3>
<ul class="flex flex-col gap-3">
    @forelse ($receipts as $receipt)
        <li>
            <time datetime="{{ $receipt->delivered_on }}">{{ $receipt->delivered_on }}</time> &middot; {{ $receipt->quantity_display }} {{ $receipt->unit }}
            @if ($receipt->cycle_id && ($showProof ?? false))
                <a href="{{ route('projects.production', $project) }}">Cycle {{ $receipt->cycle_id }}</a>
            @endif
            @if ($showProof ?? false)
                @if ($receipt->receiver_name)<p>Received by {{ $receipt->receiver_name }}</p>@endif
                <p>Proof of delivery photos</p>
                @forelse ($receipt->photos as $photo)
                    <a class="mr-3" href="{{ route('projects.delivery-photos.show', [$project, $photo->id]) }}">Photo {{ $photo->position }} for {{ $receipt->delivered_on }}</a>
                @empty
                    <p>No photos attached.</p>
                @endforelse
            @endif
            @if ($canEditReceipts)
                <p><a href="{{ route('field-officer.projects.schedule', ['project' => $project, 'activity' => $selected->id, 'receipt' => $receipt->id]) }}#receipt-form">Edit receipt for {{ $receipt->delivered_on }}</a></p>
            @endif
        </li>
    @empty
        <li>No receipts recorded.</li>
    @endforelse
</ul>
