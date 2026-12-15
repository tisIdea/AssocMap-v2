<form method="POST" action="{{ route('field-officer.projects.deliveries.update', [$project, $selected->id]) }}" class="admin-project-form">
    @csrf
    @method('PUT')
    @foreach (['item', 'quantity', 'unit', 'delivered_on'] as $field)
        <input type="hidden" name="{{ $field }}" value="{{ $selected->{$field} }}">
    @endforeach
    <x-admin.project-field name="stock_type" label="Stocking material" type="select" required>
        <option value="">Select verified stocking material</option>
        <option value="fingerlings">Fingerlings</option>
        <option value="seaweed_propagules">Seaweed propagules</option>
    </x-admin.project-field>
    @include('field-officer.receiving-site-field', ['siteFieldId' => 'historical_site_id'])
    <button class="workspace-button">Save stocking material</button>
</form>
