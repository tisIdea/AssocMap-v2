<section class="workspace-card admin-record-panel" id="registration-reference" aria-labelledby="registration-reference-heading">
    <div class="admin-record-panel-heading"><h2 id="registration-reference-heading">Registration Reference</h2></div>
    @php($reference = $association->registrationReference)
    <p class="admin-record-note">Recorded manually. AssocMap does not verify this reference with the issuing agency.</p>
    @if ($reference)
        <dl class="admin-record-facts">
            <div><dt>Issuing agency</dt><dd>{{ $reference->issuing_agency }}</dd></div>
            <div><dt>Registration number</dt><dd>{{ $reference->registration_number }}</dd></div>
            <div><dt>Supporting file</dt><dd>
                @if ($reference->attachment_path)
                    <a href="{{ route($referenceRoutes.'.registration-reference.download', $association) }}">{{ $reference->attachment_name }}</a>
                @else
                    No file attached
                @endif
            </dd></div>
        </dl>
    @else
        <p>No registration reference recorded.</p>
    @endif
    <details class="admin-confirmation" @if ($errors->any() || ($openRegistration ?? false)) open @endif>
        <summary>{{ $reference ? 'Edit registration reference' : 'Add registration reference' }}</summary>
        <form action="{{ route($referenceRoutes.'.registration-reference.update', $association) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @method('PATCH')
            @include('admin.associations.registration-reference-fields', ['reference' => $reference])
            <x-admin.project-field name="registration_attachment" label="Supporting file (optional)" type="file"
                accept=".pdf,.jpg,.jpeg,.png"
                help="Choose a PDF, JPG, JPEG, or PNG up to 5 MB. Leave blank to keep the current file." />
            @if ($reference?->attachment_path)
                <label><input type="checkbox" name="remove_attachment" value="1" @checked(old('remove_attachment'))> Remove the current supporting file</label>
                @error('remove_attachment')<p class="error" role="alert">{{ $message }}</p>@enderror
            @endif
            <div class="admin-record-actions admin-record-panel-actions">
                <button type="submit" class="workspace-button">Save registration reference</button>
            </div>
        </form>
    </details>
</section>
