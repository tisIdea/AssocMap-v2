@extends('layouts.member')

@section('title', 'Association roster')

@section('content')
    <x-admin.page-header title="Association roster" :description="$association->name"
        :back="route('member.associations.show', $association)" back-label="Back to association" />

    @if ($members->isEmpty())
        <p class="admin-record-empty">No current members are listed.</p>
    @else
        <x-admin.record-table label="Current association members" class="admin-compact-table">
            <thead>
                <tr><th scope="col">Member name</th><th scope="col">Current positions</th></tr>
            </thead>
            <tbody>
                @foreach ($members as $member)
                    <tr>
                        <th scope="row">{{ implode(' ', array_filter([$member->first_name, $member->middle_name, $member->last_name])) }}</th>
                        <td data-label="Current positions">{{ $positions->get($member->id, 'Member') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </x-admin.record-table>
    @endif
    <x-admin.record-pagination :records="$members" label="Roster pages" />
@endsection
