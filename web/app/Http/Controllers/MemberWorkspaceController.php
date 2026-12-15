<?php

namespace App\Http\Controllers;

use App\Models\Membership;
use App\Models\OfficerTerm;
use App\Services\AssociationAccountAccess;
use App\Services\AssociationActivities;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MemberWorkspaceController extends Controller
{
    public function index(Request $request, AssociationAccountAccess $access): View
    {
        $user = $request->user('web');
        abort_unless($user->is_active && $user->email_verified_at, 403);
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

    public function roster(Request $request, string $association, AssociationAccountAccess $access): Response
    {
        $membership = $this->currentMembership($request, $association, $access);
        $record = $membership->association;
        $today = now('Asia/Manila')->toDateString();
        $members = $record->memberships()->currentOn($today)
            ->select('id', 'first_name', 'middle_name', 'last_name')
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')->paginate(25);
        $positions = OfficerTerm::query()->where('association_id', $record->id)->currentOn($today)
            ->whereIn('membership_id', $members->getCollection()->modelKeys())
            ->orderBy('position')->get(['membership_id', 'position'])->groupBy('membership_id')
            ->map(fn ($terms) => $terms->pluck('position')->map(fn (string $position) => str($position)->replace('_', ' ')->title()->toString())->implode(', '));

        return response()->view('member.roster', ['association' => $record, 'members' => $members, 'positions' => $positions])
            ->header('Cache-Control', 'no-store, private');
    }

    private function currentMembership(Request $request, string $association, AssociationAccountAccess $access): Membership
    {
        $user = $request->user('web');
        abort_unless($user->is_active && $user->email_verified_at, 403);

        return $access->memberships($user)->where('association_id', $association)->with('association')->firstOrFail();
    }
}
