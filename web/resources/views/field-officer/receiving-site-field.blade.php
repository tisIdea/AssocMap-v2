<x-admin.project-field name="site_id" :id="$siteFieldId ?? 'site_id'" label="Receiving site for live inputs" type="select">
    <option value="">Select a Ready site</option>
    @foreach ($readySites as $site)
        <option value="{{ $site->id }}" @selected(old('site_id', $selected?->site_id) == $site->id)>{{ $site->name }}</option>
    @endforeach
</x-admin.project-field>
