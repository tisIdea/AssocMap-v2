<a class="rp-panel rp-status-link" href="{{ $destination }}" aria-labelledby="rp-{{ $unit }}-status">
    <h3 id="rp-{{ $unit }}-status">{{ $title }}</h3>
    @php($total = $counts->sum())
    @if ($total)
        <div class="rp-distribution">
            <div class="rp-ring" aria-hidden="true">
                <svg viewBox="0 0 100 100">
                    @php($offset = 0)
                    @foreach ($labels as $key => $label)
                        @php($share = 100 * $counts->get($key, 0) / $total)
                        @if ($share > 0)
                            <circle data-state="{{ $key }}" cx="50" cy="50" r="42" pathLength="100"
                                stroke-dasharray="{{ $share }} 100" stroke-dashoffset="-{{ $offset }}">
                                <title>{{ $label }} · {{ $counts[$key] }} of {{ $total }}</title>
                            </circle>
                        @endif
                        @php($offset += $share)
                    @endforeach
                </svg>
                <div><strong>{{ number_format($total) }}</strong>{{ Str::plural($unit, $total) }}</div>
            </div>
            <dl class="rp-breakdown">
                @foreach ($labels as $key => $label)
                    <div>
                        <dt><i aria-hidden="true" data-state="{{ $key }}"></i>{{ $label }}</dt>
                        <dd>{{ number_format($counts->get($key, 0)) }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    @else
        <p class="rp-empty">No {{ Str::plural($unit) }} match the selected filters.</p>
    @endif
</a>
