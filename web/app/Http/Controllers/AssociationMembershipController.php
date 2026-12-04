<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Services\MembershipContactService;
use App\Services\MembershipDemographics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AssociationMembershipController extends Controller
{
    public function index(string $association): Response
    {
        $association = $this->findAssociation($association);
        $memberships = $association->memberships()
            ->select('id', 'first_name', 'middle_name', 'last_name', 'joined_on', 'ended_on')
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')->simplePaginate(25);

        return response()->view('admin.associations.members.index', compact('association', 'memberships'));
    }

    public function edit(string $association, string $membership): Response
    {
        $association = $this->findAssociation($association);
        $membership = $association->memberships()->findOrFail($membership);

        return response()->view('admin.associations.members.edit', [
            'association' => $association,
            'membership' => $membership,
            'limits' => MembershipContactService::LIMITS,
            'sexOptions' => MembershipDemographics::SEX_OPTIONS,
        ]);
    }

    public function update(Request $request, string $association, string $membership, MembershipContactService $contacts): RedirectResponse
    {
        $data = $request->validate(
            MembershipContactService::rules() + MembershipDemographics::profileRules(),
            MembershipContactService::MESSAGES,
        );
        $contacts->update($request->user('web'), $association, $membership, $data);

        return redirect()->route('admin.associations.members.edit', [$association, $membership])
            ->with('status', 'Member details updated.');
    }

    private function findAssociation(string $id): Association
    {
        return Association::query()->whereNull('archived_at')->findOrFail($id);
    }
}
