<dialog id="activation-{{ $item->id }}" class="admin-area-dialog user-drawer" aria-labelledby="heading-{{ $item->id }}">
    <header class="admin-area-dialog-heading">
        <h2 id="heading-{{ $item->id }}">Account Activation</h2>
        <button type="button" class="workspace-button workspace-button-secondary" data-user-close aria-label="Close review">×</button>
    </header>
    <div class="admin-area-dialog-body">
        <strong>{{ $name }}</strong>
        <p>{{ $item->association_name }}</p>
        <dl>
            <dt>Requested email</dt>
            <dd>{{ $item->stage === 'manual' ? $item->email : \App\Services\AccountAudit::maskEmail($item->email) }}</dd>
            <dt>Verification method</dt>
            <dd>{{ $item->stage === 'manual' ? 'Manual verification with the association' : 'Verified email' }}</dd>
            <dt>Reason for review</dt><dd>{{ $item->review_reason }}</dd>
            <dt>Date requested</dt><dd>{{ $date }}</dd>
        </dl>
        <p class="workspace-notice">Confirm the member's identity and requested email with the association before approving this account.</p>
    </div>
    <footer class="user-actions">
        <button type="button" class="workspace-button workspace-button-secondary" data-user-close>Cancel</button>
        <button type="button" class="workspace-button user-deactivate" data-user-open="reject-{{ $item->id }}">Reject Sign-up</button>
        <button type="button" class="workspace-button" data-user-open="approve-{{ $item->id }}">Approve Sign-up</button>
    </footer>
</dialog>
@foreach (['approve' => "Approving this request will activate the member's account and allow them to sign in to AssocMap.", 'reject' => 'Rejecting this request will prevent account activation. The existing association membership will be preserved.'] as $decision => $message)
    <dialog id="{{ $decision }}-{{ $item->id }}" class="admin-area-dialog" aria-labelledby="{{ $decision }}-heading-{{ $item->id }}">
        <form method="POST" action="{{ route('admin.claims.activations.'.$decision, ['membership' => $item->id] + $filters) }}">
            @csrf
            <input type="hidden" name="request_id" value="{{ $item->request_id }}">
            <div class="admin-area-dialog-body">
                <h2 id="{{ $decision }}-heading-{{ $item->id }}">{{ ucfirst($decision) }} Sign-up?</h2>
                <p><strong>{{ $name }}</strong><br>{{ $item->association_name }}</p>
                <p>{{ $message }}</p>
            </div>
            <footer class="user-actions">
                <button type="button" class="workspace-button workspace-button-secondary" data-user-close>Cancel</button>
                <button @class(['workspace-button', 'user-deactivate' => $decision === 'reject'])>{{ ucfirst($decision) }} Sign-up</button>
            </footer>
        </form>
    </dialog>
@endforeach

<details>
    <summary class="cursor-pointer text-blue-800 underline">Resolve abandoned sign-up</summary>
    <form method="post" class="admin-project-form" action="{{ route('admin.activations.cancel',$item->id) }}">
        @csrf
        <input type="hidden" name="request_id" value="{{ $item->request_id }}">
        <label>Reason<input name="reason" class="block w-full border p-2" required maxlength="500"></label>
        <label><input type="checkbox" name="identity_checked" required> I confirmed this request is unused.</label>
        <button class="workspace-button">Cancel pending activation</button>
    </form>
</details>
