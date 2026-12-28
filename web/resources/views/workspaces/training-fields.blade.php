<label>Training title
    <input name="title" value="{{ $record?->title }}" placeholder="Enter training title" maxlength="150" required>
</label>
@if (! $record)
    <div class="training-field-pair">
        <label>Training date
            <input type="date" name="scheduled_on" min="{{ $earliest }}" max="9999-12-31" aria-describedby="training-earliest" required>
        </label>
        <label>Start time (PHT)<input type="time" name="scheduled_time" required></label>
    </div>
    <small id="training-earliest">Schedule at least 7 calendar days ahead. Earliest date {{ \Carbon\CarbonImmutable::parse($earliest)->format('M j, Y') }}.</small>
@endif
<label>Venue
    <input name="venue" value="{{ $record?->location }}" placeholder="Enter venue" maxlength="500" required>
</label>
<label>Training description / objectives
    <textarea name="description" rows="4" maxlength="4000" placeholder="Outline session topics and objectives" required>{{ $record?->description }}</textarea>
</label>
