@php
    $count = count($table['rows']);
    $pages = max(1, (int) ceil($count / 25));
    $current = min($filters['page'] ?? 1, $pages);
    $numeric = ['count', 'actual', 'revenue', 'expense', 'stocked', 'harvest', 'quantity', 'approved', 'period_received', 'received', 'remaining', 'held', 'accepted_excess'];
    $optional = ['expense', 'revenue', 'weight_basis', 'unit', 'quantity', 'loss', 'end', 'resolved_on', 'loss_state', 'follow_up'];
@endphp

<section class="workspace-card rp-section" id="{{ $sectionId }}" tabindex="-1">
    <header>
        <h2>{{ $table['title'] }}</h2>
        <span>{{ number_format($count) }} {{ Str::plural('record', $count) }}</span>
    </header>
    @if (!$count)
        <p class="rp-empty">No records match these filters.</p>
    @else
        <div class="rp-table-region" tabindex="0" role="region" aria-label="{{ $table['title'] }}">
            <table class="rp-table rp-records" role="table">
                <thead>
                    <tr>
                        @foreach ($table['columns'] as $key => $label)
                            <th scope="col" @class(['rp-number' => in_array($key, $numeric, true)])>{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach (array_slice($table['rows'], ($current - 1) * 25, 25) as $row)
                        <tr>
                            @foreach ($table['columns'] as $key => $label)
                                @if ($loop->first)
                                    <th scope="row">{{ $row[$key] ?? 'Unavailable' }}</th>
                                @elseif ($tab === 'actions' && $key === 'action')
                                    <td data-label="{{ $label }}"><a href="{{ $detail($row['source'], ['project' => $row['project_id']]) }}">{{ $row['action'] }}</a></td>
                                @else
                                    <td data-label="{{ $label }}" @class(['rp-number' => in_array($key, $numeric, true)])>
                                        <span>{{ $row[$key] ?? (in_array($key, $optional, true) ? '—' : 'Unavailable') }}</span>
                                    </td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($pages > 1)
            <nav class="rp-pages" aria-label="{{ $table['title'] }} pages">
                @if ($current > 1)
                    <a href="{{ $url(['page' => $current - 1]) }}#{{ $sectionId }}">Previous</a>
                @endif
                <span>Page {{ $current }} of {{ $pages }}</span>
                @if ($current < $pages)
                    <a href="{{ $url(['page' => $current + 1]) }}#{{ $sectionId }}">Next</a>
                @endif
            </nav>
        @endif
    @endif
</section>
