@use('App\Models\AssociationRegistrationReference')

<div class="admin-form-grid">
    <x-admin.project-field name="issuing_agency" label="Issuing agency" type="select" required>
        <option value="">Select an issuing agency</option>
        @foreach (AssociationRegistrationReference::AGENCIES as $agency)
            <option value="{{ $agency }}" @selected(old('issuing_agency', $reference?->issuing_agency) === $agency)>{{ $agency }}</option>
        @endforeach
    </x-admin.project-field>
    <x-admin.project-field name="registration_number" label="Registration number" maxlength="150"
        :value="$reference?->registration_number" required />
</div>
