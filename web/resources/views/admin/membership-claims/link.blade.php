<section class="workspace-card admin-record-panel account-link" aria-labelledby="link-heading">
    <header class="admin-record-panel-heading">
        <h2 id="link-heading">Link an Existing Account</h2>
        <p>Connect a former member’s existing account to their new membership without creating another account.</p>
    </header>
    <form method="post" action="{{ route('admin.claims.preview') }}" data-account-link data-roster-url="{{ route('admin.claims.roster') }}" autocomplete="off">
        @csrf
        <fieldset>
            <legend>1. Find existing account</legend>
            <div class="admin-field">
                <label for="former-email">Existing account email</label>
                <input id="former-email" type="email" name="email" maxlength="254" required value="{{ old('email') }}">
            </div>
        </fieldset>
        <fieldset>
            <legend>2. Select new membership</legend>
            <div class="link-sources">
                <label class="claim-option"><input type="radio" name="source" value="online" @checked(old('source') !== 'imported')> Online Application</label>
                <label class="claim-option"><input type="radio" name="source" value="imported" @checked(old('source') === 'imported')> Imported Roster</label>
            </div>
            <fieldset data-source="online">
                <legend class="workspace-sr-only">Online Application</legend>
                <p class="admin-record-note">Enter the tracking number from the member’s new approved application.</p>
                <div class="admin-field">
                    <label for="new-tracking">Complete tracking number</label>
                    <input id="new-tracking" type="password" name="tracking_number" maxlength="100" autocomplete="off" required>
                </div>
            </fieldset>
            <fieldset data-source="imported" disabled hidden>
                <legend class="workspace-sr-only">Imported Roster</legend>
                <p class="admin-record-note">Select the association and the member from its imported roster. A tracking number is not required.</p>
                <div class="admin-field">
                    <label for="destination">Destination association</label>
                    <select name="association_id" id="destination" required>
                        <option value="">Select association</option>
                        @foreach ($destinations as $id => $name)
                            <option value="{{ $id }}" @selected(old('association_id') === $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="admin-field">
                    <label for="roster-name">Member name</label>
                    <input id="roster-name" type="search" name="search" maxlength="100" required>
                </div>
                <button class="workspace-button workspace-button-secondary" type="button" data-find-member>Search roster</button>
                <p class="admin-record-note" role="status" data-roster-status></p>
                <div class="admin-field">
                    <label for="roster-member">Imported member</label>
                    <select id="roster-member" name="membership_id" required><option value="">Select member</option></select>
                </div>
            </fieldset>
        </fieldset>
        <fieldset>
            <legend>3. Verify identity</legend>
            <p class="admin-record-note">Check both membership records and confirm account ownership using independent evidence.</p>
            <div class="admin-field">
                <label for="return-birth">Member’s date of birth</label>
                <input id="return-birth" type="date" name="birth_date" required>
            </div>
        </fieldset>
        <button type="submit" class="workspace-button">Review and confirm</button>
    </form>
</section>
