@props(['label', 'heading', 'secondary' => false])

<button type="button" {{ $attributes->class(['workspace-button', 'workspace-button-secondary' => $secondary]) }} data-confirm-open aria-haspopup="dialog">{{ $label }}</button>
<dialog class="admin-area-dialog" aria-label="{{ $heading }}">
    <div class="admin-area-dialog-body grid gap-4 break-words">
        <h2>{{ $heading }}</h2>
        <div>{{ $slot }}</div>
        <div class="flex flex-wrap gap-3">
            <button type="button" class="workspace-button workspace-button-secondary" data-confirm-close autofocus>Go back</button>
            <button type="submit" class="workspace-button">Confirm</button>
        </div>
    </div>
</dialog>
