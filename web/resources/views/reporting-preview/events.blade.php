@php
    $eventIcons = ['deliveries'=>'briefcase','trainings'=>'graduation-cap','cycle'=>'layers','harvest'=>'chart','visits'=>'calendar','issues'=>'bell','resolution'=>'check','sales'=>'receipt'];
    $eventsByDay = collect($events)->groupBy('date');
@endphp
@forelse($eventsByDay as $date => $rows)
    <h3 class="rp-day" data-event-date="{{ $date }}"><time datetime="{{ $date }}">{{ \Illuminate\Support\Carbon::parse($date)->format('F j, Y') }}</time></h3>
    <ol class="rp-event-list">
        @foreach($rows as $event)
            <li class="rp-event rp-event-{{ $event['type'] }}" data-event-row>
                <span class="rp-event-icon"><x-icon :name="$eventIcons[$event['type']] ?? 'calendar'" /></span>
                <div class="rp-event-copy"><strong data-event-title>{{ $event['title'] }}</strong><p>{{ $event['project'] }} · {{ $event['association'] }}</p><small data-event-detail>{{ $event['detail'] }}</small></div>
                @if(!($compact ?? false))
                    <button class="rp-btn" type="button" data-event-open data-date="{{ $date }}" data-title="{{ $event['title'] }}" data-project="{{ $event['project'] }}" data-association="{{ $event['association'] }}" data-detail="{{ $event['detail'] }}">Details</button>
                @endif
            </li>
        @endforeach
    </ol>
@empty
    <p class="rp-empty">No activities match the selected filters.</p>
@endforelse
