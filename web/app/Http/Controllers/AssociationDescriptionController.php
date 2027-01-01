<?php

namespace App\Http\Controllers;

use App\Models\AccountRole;
use App\Services\AssociationDescription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AssociationDescriptionController extends Controller
{
    public function __invoke(Request $request, string $association, AssociationDescription $description): RedirectResponse
    {
        $actor = $request->user('web');
        $validated = $request->validate(['description' => ['present', 'nullable', 'string', 'max:2000']]);
        $description->update($actor, $association, $validated['description']);

        $route = match ($actor->role) {
            AccountRole::Admin => 'admin.associations.show',
            AccountRole::FieldOfficer => 'field-officer.associations.show',
            AccountRole::AssociationMember => 'member.associations.show',
        };

        return redirect()->route($route, $association)->with('status', 'Association description saved.');
    }
}
