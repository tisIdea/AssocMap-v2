{{-- Include once in each layout. The local-only switch controls previews, not server access. --}}
@if (config('app.env') === 'local')
    <aside class="development-test-panel" aria-label="Development testing">
        <button type="button" class="development-test-move" data-development-test-move aria-label="Move development testing control" title="Drag to move; use arrow keys to reposition">⠿</button>
        <button type="button" data-development-test-mode aria-pressed="false"><span class="development-test-dot" aria-hidden="true"></span><span data-development-test-label>Development testing: Off</span></button>
    </aside>
@endif
