<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssociationReferenceRequest;
use App\Services\AssociationRegistrationReferences;
use App\Services\AssociationWorkflowAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FieldOfficerAssociationController extends Controller
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public function show(Request $request, string $association): Response
    {
        $record = $this->access->fieldOfficerAssociation($request->user('web'), $association)
            ->load('barangay.municipality', 'registrationReference');

        return response()->view('field-officer.association', ['association' => $record])->header('Cache-Control', 'no-store, private');
    }

    public function createRoster(Request $request, string $association): Response
    {
        $record = $this->access->fieldOfficerAssociation($request->user('web'), $association);
        abort_unless($record->initial_roster_pending, 409, 'The initial roster has already been imported.');

        return response()->view('field-officer.import-roster', ['association' => $record])->header('Cache-Control', 'no-store, private');
    }

    public function updateReference(AssociationReferenceRequest $request, string $association, AssociationRegistrationReferences $references): RedirectResponse
    {
        $actor = $request->user('web');
        $record = $this->access->fieldOfficerAssociation($actor, $association);
        $references->update($actor, $record, $request->validated());

        return redirect()->route('field-officer.associations.show', $record)->with('status', 'Registration reference saved.');
    }

    public function downloadReference(Request $request, string $association, AssociationRegistrationReferences $references): StreamedResponse
    {
        return $references->download($this->access->fieldOfficerAssociation($request->user('web'), $association));
    }
}
