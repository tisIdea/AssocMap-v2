<?php

namespace App\Http\Controllers;

use App\Models\AccountRole;
use App\Services\AssociationCovers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class AssociationCoverController extends Controller
{
    public function __invoke(Request $request, string $association, AssociationCovers $covers): RedirectResponse
    {
        $actor = $request->user('web');
        $remove = $request->isMethod('delete');
        if (! $remove) {
            $request->validate([
                'cover' => ['bail', 'required', 'file', 'max:5120', 'extensions:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png'],
            ], [
                'cover.max' => 'Choose a cover photo no larger than 5 MB.',
                'cover.uploaded' => 'The upload failed. Check the server upload limit and choose a photo up to 5 MB.',
            ]);
        }

        $covers->change($actor, $association, $remove ? null : $request->file('cover'));
        $route = match ($actor->role) {
            AccountRole::Admin => 'admin.associations.show',
            AccountRole::FieldOfficer => 'field-officer.associations.show',
            AccountRole::AssociationMember => 'member.associations.show',
        };

        return redirect()->route($route, $association)
            ->with('status', $remove ? 'Association cover photo removed.' : 'Association cover photo saved.');
    }
}
