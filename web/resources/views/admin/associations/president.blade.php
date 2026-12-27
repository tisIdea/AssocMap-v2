@extends($fieldOfficer ? 'layouts.field-officer' : 'layouts.admin')

@section('title', 'Manage association officers')

@section('content')
    <x-admin.page-header title="Manage association officers" :description="$association->name"
        :back="route($fieldOfficer ? 'field-officer.associations.show' : 'admin.associations.show', $association)" back-label="Back to association" />
    <x-admin.feedback heading="The officer change could not be saved." />

    @php
        $endable = $memberships->filter(fn ($member) => $positions[$member->id] && !in_array('president', $positions[$member->id], true));
        $labels = $memberships->mapWithKeys(fn ($member) => [$member->id => trim($member->first_name.' '.$member->middle_name.' '.$member->last_name)
            .' - '.str($positions[$member->id][0] ?? 'member')->replace('_', ' ')->title().' #'.$member->id]);
        $updateUrl = route($fieldOfficer ? 'field-officer.associations.officers.update' : 'admin.associations.president.update', $association);
    @endphp
    <div class="admin-record-sections">
        <section class="workspace-card admin-record-panel" aria-label="Officer appointment">
            <p class="admin-record-note">Officer changes take effect today in Manila. The previous term stays in the association’s history.</p>
            @if ($memberships->isEmpty())
                <p class="admin-record-empty">An officer must come from the current association roster. No eligible members are recorded.</p>
            @else
                <form class="admin-stacked-form" method="POST" action="{{ $updateUrl }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="roster_revision" value="{{ $rosterRevision }}">
                    <x-admin.project-field name="position" label="Officer position" type="select" required>
                        @foreach (\App\Services\AssociationOfficerService::POSITIONS as $position)
                            <option value="{{ $position }}" @selected(old('position', 'president') === $position)>{{ str($position)->replace('_', ' ')->title() }}</option>
                        @endforeach
                    </x-admin.project-field>
                    <x-admin.project-field name="membership_id" label="Current member" type="select" required>
                        <option value="">Select a current member</option>
                        @foreach ($memberships as $membership)
                            <option value="{{ $membership->id }}" @selected(old('membership_id') == $membership->id)>
                                {{ $labels[$membership->id] }}
                            </option>
                        @endforeach
                    </x-admin.project-field>
                    <button class="workspace-button" type="submit">Save appointment</button>
                </form>
            @endif
        </section>
    @if ($endable->isNotEmpty())
        <section class="workspace-card admin-record-panel" aria-labelledby="end-term-heading">
            <div class="admin-record-panel-heading"><h2 id="end-term-heading">End an officer term</h2></div>
            <p class="admin-record-note">The officer returns to Member today. Their membership and account restrictions stay in place. For a President, appoint a successor instead.</p>
            <form class="admin-stacked-form" method="POST" action="{{ $updateUrl }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="roster_revision" value="{{ $rosterRevision }}">
                <input type="hidden" name="position" value="member">
                <div class="admin-field">
                    <label for="ending-officer">Current officer</label>
                    <select id="ending-officer" name="membership_id" required>
                        <option value="">Choose an officer</option>
                        @foreach ($endable as $member)
                            <option value="{{ $member->id }}">{{ $labels[$member->id] }}</option>
                        @endforeach
                    </select>
                </div>
                <x-admin.project-field name="reason" type="textarea" label="Reason for ending the term" required maxlength="500" rows="3" />
                <button class="workspace-button" type="submit">End officer term</button>
            </form>
        </section>
    @endif
    @if (!$fieldOfficer && $memberships->count() > 1 && $positions->filter()->isNotEmpty())
        <section class="workspace-card admin-record-panel" aria-labelledby="swap-heading">
            <div class="admin-record-panel-heading"><h2 id="swap-heading">Swap positions</h2></div>
            <p class="admin-record-note">Both positions change together. Choose two current members with different positions.</p>
            <form class="admin-stacked-form" method="POST" action="{{ route('admin.associations.officers.swap', $association) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="roster_revision" value="{{ $rosterRevision }}">
                @foreach (['first_membership_id' => 'First member', 'second_membership_id' => 'Second member'] as $field => $label)
                    <x-admin.project-field :name="$field" :label="$label" type="select" required>
                        <option value="">Choose a member</option>
                        @foreach ($labels as $id => $memberLabel)
                            <option value="{{ $id }}">{{ $memberLabel }}</option>
                        @endforeach
                    </x-admin.project-field>
                @endforeach
                <button class="workspace-button" type="submit">Swap positions</button>
            </form>
        </section>
    @endif
    </div>
@endsection
