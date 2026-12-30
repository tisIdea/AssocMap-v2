<p class="training-notice" data-training-offline hidden role="status">You are offline. Reconnect to save this training.</p>
<div class="training-error" data-training-error role="alert" tabindex="-1" hidden></div>
<p data-training-progress role="status" hidden>Saving training…</p>
<section class="training-notice" data-training-uncertain hidden role="status">
    <strong>Unable to confirm the save</strong>
    <p>Retry the same submission or check the calendar before starting another.</p>
    <button type="button" class="workspace-button" data-training-retry>Retry same submission</button>
    <a class="workspace-button workspace-button-secondary" href="{{ route($calendarRoute, $calendarParams) }}">Check calendar</a>
</section>
