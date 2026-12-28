<div class="rp-page-heading"><h2>Timeline</h2><span>{{ count($data['timeline']) }} recorded activities</span></div>
<section class="rp-panel rp-timeline">
    <h2 class="rp-panel-title">Project activities</h2>
    <div class="rp-timeline-controls">
        <label for="timeline-search">Search activities</label><input id="timeline-search" form="rp-filters" name="q" type="search" placeholder="Project, association or activity" value="{{ $filters['q'] ?? '' }}" data-timeline-search><button form="rp-filters" class="rp-btn" type="submit">Search</button>
        <span data-timeline-count>{{ count($data['timeline']) }} activities</span>
    </div>
    <div class="rp-feed rp-feed-full" tabindex="0" aria-label="Chronological activity feed" data-feed>
        @include('reporting-preview.events',['events'=>$data['timeline'],'compact'=>false])
        <p hidden class="rp-empty" data-search-empty>No visible activities match the search.</p>
    </div>
    <dialog class="rp-event-dialog" data-event-dialog aria-labelledby="event-dialog-title">
        <div class="rp-panel-title"><h2 id="event-dialog-title" data-dialog-title>Activity details</h2><button class="rp-btn" type="button" data-dialog-close aria-label="Close details">×</button></div>
        <dl><div><dt>Activity date</dt><dd data-dialog-date></dd></div><div><dt>Project</dt><dd data-dialog-project></dd></div><div><dt>Association</dt><dd data-dialog-association></dd></div><div><dt>Recorded details</dt><dd data-dialog-detail></dd></div></dl>
    </dialog>
</section>
