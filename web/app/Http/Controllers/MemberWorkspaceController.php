<?php

namespace App\Http\Controllers;

use App\Models\Membership;
use App\Services\AssociationAccountAccess;
use App\Services\AssociationActivities;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MemberWorkspaceController extends Controller
{
    public function index(Request $request, AssociationAccountAccess $access): View
    {
        $user = $request->user('web');
        abort_unless($access->hasActiveVerifiedAssociationAccount($user), 403);
        $memberships = $access->memberships($user)->with('association')->orderBy('association_id')->get();

        return view('member.index', compact('memberships'));
    }

    public function activities(Request $request, string $association, AssociationAccountAccess $access, AssociationActivities $activities): View
    {
        $data = DB::transaction(function () use ($request, $association, $access, $activities): array {
            $membership = $this->currentMembership($request, $association, $access);
            $tab = $request->query('tab') === 'completed' ? 'completed' : 'upcoming';

            return [
                'membership' => $membership,
                'tab' => $tab,
                'activities' => $activities->feed($membership->association_id, $tab),
            ];
        }, 3);

        return view('member.activities', $data);
    }

    public function show(Request $request, string $association, AssociationAccountAccess $access): View
    {
        $membership = $this->currentMembership($request, $association, $access);
        $positions = $access->positions($membership);
        $projects = $membership->association->projects()->whereNull('archived_at')
            ->orderBy('project_name')->paginate(20);

        return view('member.association', compact('membership', 'positions', 'projects'));
    }

    private function currentMembership(Request $request, string $association, AssociationAccountAccess $access): Membership
    {
        $user = $request->user('web');
        abort_unless($access->hasActiveVerifiedAssociationAccount($user), 403);

        return $access->memberships($user)->where('association_id', $association)->with('association')->firstOrFail();
    }
}
