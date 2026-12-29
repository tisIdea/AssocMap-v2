@php
    $page=$filters['page']??1;
    $count=count($table['rows']);
    $pages=max(1,ceil($count/25));
    $current=min($page,$pages);
@endphp
<section class="rp-section">
    <h2>{{ $table['title'] }} <small>{{ number_format($count) }} {{ Str::plural('record',$count) }}</small></h2>
    @if(!$count)
        <p class="rp-empty">No records match these filters.</p>
    @else
        <div class="rp-table-region" tabindex="0" role="region" aria-label="{{ $table['title'] }}">
            <table class="rp-table">
                <thead><tr>@foreach($table['columns'] as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach(array_slice($table['rows'],($current-1)*25,25) as $row)
                        <tr>@foreach($table['columns'] as $key=>$label)
                            <td>{{ $row[$key]??(in_array($key,['expense','revenue','weight_basis','unit','quantity','loss','end','resolved_on','loss_state','follow_up'],true)?'—':'Unavailable') }}</td>
                        @endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($pages>1)
            <nav aria-label="{{ $table['title'] }} pages">
                @if($current>1)<a href="{{ $url(['page'=>$current-1]) }}">Previous</a>@endif
                Page {{ $current }} of {{ $pages }}
                @if($current<$pages)<a href="{{ $url(['page'=>$current+1]) }}">Next</a>@endif
            </nav>
        @endif
    @endif
</section>
