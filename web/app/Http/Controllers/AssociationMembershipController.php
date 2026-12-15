<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Services\AssociationWorkflowAccess;
use App\Services\MembershipContactService;
use App\Services\MembershipDemographics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AssociationMembershipController extends Controller
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public function index(Request $request, string $association): Response
    {
        $fieldOfficer = $request->routeIs('field-officer.associations.members.*');
        $association = $this->findAssociation($request, $association);
        $memberships = $association->memberships()
            ->select('id', 'first_name', 'middle_name', 'last_name', 'joined_on', 'ended_on')
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')->simplePaginate(25);

        return response()->view('admin.associations.members.index', compact('association', 'memberships', 'fieldOfficer'));
    }

    public function edit(Request $request, string $association, string $membership): Response
    {
        $association = $this->findAssociation($request, $association);
        $membership = $association->memberships()->findOrFail($membership);

        return response()->view('admin.associations.members.edit', [
            'association' => $association,
            'membership' => $membership,
            'fieldOfficer' => $request->routeIs('field-officer.associations.members.*'),
            'limits' => MembershipContactService::LIMITS,
            'sexOptions' => MembershipDemographics::SEX_OPTIONS,
        ]);
    }

    public function update(Request $request, string $association, string $membership, MembershipContactService $contacts): RedirectResponse
    {
        $fieldOfficer = $request->routeIs('field-officer.associations.members.*');
        if ($fieldOfficer) {
            $this->findAssociation($request, $association);
        }

        $data = $request->validate(
            MembershipContactService::rules() + MembershipDemographics::profileRules(),
            MembershipContactService::MESSAGES,
        );
        $contacts->update($request->user('web'), $association, $membership, $data);

        return redirect()->route($fieldOfficer ? 'field-officer.associations.members.edit' : 'admin.associations.members.edit', [$association, $membership])
            ->with('status', 'Member details updated.');
    }

    private function findAssociation(Request $request, string $id): Association
    {
        if ($request->routeIs('field-officer.associations.members.*')) {
            return $this->access->fieldOfficerAssociation($request->user('web'), $id);
        }

        return Association::query()->whereNull('archived_at')->findOrFail($id);
    }
}
