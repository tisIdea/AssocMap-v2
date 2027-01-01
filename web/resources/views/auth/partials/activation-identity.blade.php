<form class="activation-form" method="POST" action="{{ route('account.signup.store') }}">
    @csrf
    <div class="activation-field">
        <label for="association_id">Association <span aria-hidden="true">*</span></label>
        <select id="association_id" name="association_id" required>
            <option value="">Select an association</option>
            @foreach ($associations as $association)
                <option value="{{ $association->id }}" @selected(old('association_id') === $association->id)>{{ $association->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="activation-fields activation-given-names">
        <div class="activation-field">
            <label for="first_name">First name <span aria-hidden="true">*</span></label>
            <input id="first_name" name="first_name" value="{{ old('first_name') }}" placeholder="e.g. Elena" maxlength="255" autocomplete="given-name" required>
        </div>
        <div class="activation-field">
            <label for="middle_name">Middle name <small>(optional)</small></label>
            <input id="middle_name" name="middle_name" value="{{ old('middle_name') }}" placeholder="e.g. Santos" maxlength="255" autocomplete="additional-name">
        </div>
    </div>
    <div class="activation-fields @if (! $actor) activation-family-name @endif">
        <div class="activation-field">
            <label for="last_name">Last name <span aria-hidden="true">*</span></label>
            <input id="last_name" name="last_name" value="{{ old('last_name') }}" placeholder="e.g. Reyes" maxlength="255" autocomplete="family-name" required>
        </div>
        @unless ($actor)
            <div class="activation-field">
                <label for="suffix">Suffix <small>(optional)</small></label>
                <select id="suffix" name="suffix" autocomplete="honorific-suffix">
                    <option value="">None</option>
                    @foreach (['Jr.', 'Sr.', 'II', 'III', 'IV', 'V', 'Other'] as $suffix)
                        <option value="{{ $suffix }}" @selected(old('suffix') === $suffix)>{{ $suffix }}</option>
                    @endforeach
                </select>
            </div>
        @endunless
    </div>
    @unless ($actor)
        <div class="activation-field activation-other-suffix">
            <label for="other-suffix">Other suffix</label>
            <input id="other-suffix" name="other_suffix" maxlength="30" value="{{ old('other_suffix') }}">
        </div>
    @endunless
    @if ($actor)
        <div class="activation-field">
            <label for="claim-email">Email address</label>
            <input id="claim-email" name="email" type="email" value="{{ $actor->email }}" readonly maxlength="255" autocomplete="email" required>
        </div>
    @else
        <div class="activation-field">
            <label for="birth_date">Birthdate <span aria-hidden="true">*</span></label>
            <input id="birth_date" name="birth_date" type="date" value="{{ old('birth_date') }}"
                max="{{ $latestEligibleBirthDate }}" autocomplete="bday" aria-describedby="activation-age-help" required>
            <p id="activation-age-help">You must be at least 18 years old.</p>
        </div>
    @endif
    <button class="activation-button" type="submit">
        <x-workspace-icon name="members" />
        {{ $actor ? 'Submit claim' : 'Check membership' }}
    </button>
</form>
