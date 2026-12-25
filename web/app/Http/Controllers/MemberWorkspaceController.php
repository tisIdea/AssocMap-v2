<?php

namespace App\Http\Controllers;

use App\Models\Membership;
use App\Models\Project;
use App\Services\AssociationAccountAccess;
use App\Services\AssociationActivities;
use App\Support\ProjectSchema;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MemberWorkspaceController extends Controller
{
    public function index(Request $request, AssociationAccountAccess $access): View
    {
        $user = $request->user('web');
        abort_unless($user->is_active && $user->hasVerifiedAssociationIdentity(), 403);
        $membership = $access->memberships($user)->with('association')->first();

        return $membership === null ? view('member.index') : $this->associationPage($request, $membership, $access);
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

        return $this->associationPage($request, $membership, $access);
    }

    private function associationPage(Request $request, Membership $membership, AssociationAccountAccess $access): View
    {
        $positions = $access->positions($membership);
        $projectCounts = ProjectSchema::available()
            ? Project::query()->visibleTo($request->user('web'))->where('association_id', $membership->association_id)
                ->groupBy('implementation_status')->selectRaw('implementation_status, count(*) as total')
                ->pluck('total', 'implementation_status')
            : collect();

        return view('member.association', compact('membership', 'positions', 'projectCounts'));
    }

    public function roster(Request $request, string $association, AssociationAccountAccess $access): Response
    {
        $membership = $this->currentMembership($request, $association, $access);
        $record = $membership->association;
        $today = now('Asia/Manila')->toDateString();
        $members = $record->memberships()->currentOn($today)
            ->select('id', 'first_name', 'middle_name', 'last_name', 'suffix')
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')->paginate(25);
        $positions = $access->rosterLabels($record->id, $members->getCollection()->modelKeys());

        return response()->view('member.roster', ['association' => $record, 'members' => $members, 'positions' => $positions])
            ->header('Cache-Control', 'no-store, private');
    }

    private function currentMembership(Request $request, string $association, AssociationAccountAccess $access): Membership
    {
        $user = $request->user('web');
        abort_unless($user->is_active && $user->hasVerifiedAssociationIdentity(), 403);

        return $access->memberships($user)->where('association_id', $association)->with('association')->firstOrFail();
    }
}
