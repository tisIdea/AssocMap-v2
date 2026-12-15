@extends('layouts.field-officer')

@section('title', 'Import initial roster')

@section('content')
    <x-admin.page-header title="Import initial roster" :description="$association->name"
        :back="route('field-officer.associations.show', $association)" back-label="Back to association" />
    <x-admin.feedback heading="Check the roster upload." />

    <form class="workspace-card admin-record-panel" method="POST"
        action="{{ route('field-officer.associations.roster.preview', $association) }}" enctype="multipart/form-data">
        @csrf
        <p><a href="{{ route('field-officer.associations.roster.template', $association) }}">Download the CSV template</a></p>
        <x-admin.project-field name="members_csv" label="Member roster CSV" type="file" accept=".csv,text/csv"
            help="Use a UTF-8 CSV up to 2 MB and 1,000 rows. Preserve leading zeroes in identifiers and phone numbers. Use YYYY-MM-DD for birth dates." required />
        <button class="workspace-button" type="submit">Preview roster</button>
    </form>
@endsection
