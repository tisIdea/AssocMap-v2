<div class="rp-page-heading"><h2>Follow-up actions</h2><span>Review suggested next steps</span></div>
<p class="rp-inline-note">These items are flagged using fixed rules and recorded information through {{ $data['asOf'] }}. Outstanding items may predate the selected start date. They are not optimized recommendations; verify each item before acting.</p>
<p class="rp-inline-note">Rule order: 1 critical issues; 2 high-severity issues; 3 visit follow-ups; 4 outstanding deliveries; 5 comparable harvest shortfalls. Earlier recorded items come first within each group.</p>
<section class="rp-panel rp-accent-amber">
    <h2 class="rp-panel-title">Needs follow-up <a href="{{ $link(['tab' => 'reports', 'report' => 'follow-ups']) }}">Full report →</a></h2>
    <div class="rp-table-region" tabindex="0" aria-label="Suggested follow-up actions">
        <table class="rp-table">
            <thead><tr><th scope="col">Rule priority</th><th scope="col">Item</th><th scope="col">Why flagged</th><th scope="col">Suggested next step</th></tr></thead>
            <tbody>
                @forelse($data['followUps'] as $item)
                    <tr><td>{{ $item['priority'] }}</td><td><strong>{{ $item['title'] }}</strong><small>{{ $item['project'] }}</small></td><td>{{ $item['reason'] }}</td><td><a href="{{ $link(['tab' => 'reports', 'report' => $item['report'], 'from' => min($filters['from'], $item['date'] ?? $filters['from'])]) }}">{{ $item['action'] }}</a></td></tr>
                @empty
                    <tr><td colspan="4">No follow-up items for this selection.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
<p class="rp-inline-note">Automated prescriptive recommendations are not yet available.</p>
