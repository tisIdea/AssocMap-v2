@props(['association', 'action'])

<form method="POST" action="{{ $action }}" class="admin-stacked-form association-description-form">
    @csrf
    @method('PATCH')
    <x-admin.project-field id="association-description" name="description" type="textarea"
        label="Public association description" :value="$association->description" maxlength="2000" rows="4"
        help="Visible to the public. Use up to 2,000 characters. Leave blank to remove the description." />
    <button type="submit" class="workspace-button">Save description</button>
</form>
