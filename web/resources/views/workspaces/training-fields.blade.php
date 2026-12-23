<label>Training title / topic
    <input name="title" value="{{ $record?->title }}" maxlength="150" required>
</label>
<label>Description / objectives
    <textarea name="description" rows="4" maxlength="4000" required>{{ $record?->description }}</textarea>
</label>
<label>Venue
    <input name="venue" value="{{ $record?->location }}" maxlength="500" required>
</label>
