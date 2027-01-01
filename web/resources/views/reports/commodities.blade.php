@forelse ($dashboard['commodities'] as $group)
    <div class="rp-commodity">
        <p class="rp-hint">{{ $group['system'] ?? 'System unspecified' }} · {{ $group['unit'] }}@if ($group['basis']) · {{ ucfirst($group['basis']) }}@endif</p>
        @foreach ($group['totals'] as $name => $amount)
            <div class="rp-comparison">
                <span>{{ $name }}</span>
                <strong>{{ $amount }} {{ $group['unit'] }}</strong>
                @if ($group['maximum']->isPositive())
                    <meter aria-label="{{ $name }} harvest relative to largest in group" min="0" max="{{ $group['maximum'] }}" value="{{ $amount }}"></meter>
                @endif
            </div>
        @endforeach
    </div>
@empty
    <p class="rp-empty">No harvests in this selection.</p>
@endforelse
