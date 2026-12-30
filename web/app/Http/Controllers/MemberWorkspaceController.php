<?php

namespace App\Http\Controllers;

use App\Http\Requests\MemberRosterRequest;
use App\Http\Requests\MembershipLifecycleRequest;
use App\Models\AssociationPosition;
use App\Models\Membership;
use App\Services\AssociationAccountAccess;
use App\Services\AssociationActivities;
use App\Services\AssociationDashboard;
use App\Services\MembershipLifecycle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MemberWorkspaceController extends Controller
{
    public function __construct(private AssociationDashboard $dashboard) {}

    public function index(Request $request, AssociationAccountAccess $access): View
    {
        $user = $request->user('web');
        abort_unless($user->is_active && $user->hasVerifiedAssociationIdentity(), 403);
        $membership = $access->memberships($user)->with(['association', 'associationRole', 'officerTerms'])->first();

        return $membership === null ? view('member.index') : $this->associationPage($request, $membership);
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

        return $this->associationPage($request, $membership);
    }

    private function associationPage(Request $request, Membership $membership): View
    {
        return view('member.association', $this->dashboard->data($request->user(), $membership));
    }

    public function roster(MemberRosterRequest $request, string $association, AssociationAccountAccess $access): Response
    {
        $membership = $this->currentMembership($request, $association, $access);
        $record = $membership->association;
        $filters = $request->validated();
        $manageLifecycle = $access->canActAs($request->user('web'), $record->id, AssociationPosition::President->value);
        $archived = ($filters['status'] ?? null) === 'archived';
        abort_if($archived && ! $manageLifecycle, 403);
        $today = today('Asia/Manila');
        $query = $record->memberships();
        $archived ? $query->awaitingRestoration() : $query->currentOn($today->toDateString());
        if (isset($filters['q'])) {
            $query->matchingRosterName($filters['q']);
        }
        $position = $filters['position'] ?? null;
        if ($position === AssociationPosition::Member->value) {
            $query->whereNot(fn ($member) => $member->holdingPositions(AssociationPosition::OFFICER_CODES));
        } elseif ($position !== null) {
            $query->holdingPositions([$position]);
        }
        $members = $query->select('id', 'first_name', 'middle_name', 'last_name', 'suffix', 'birth_date', 'archived_on', 'ended_on')
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')->paginate(25)->appends($filters);
        $positions = $archived ? collect() : $access->rosterLabels($record->id, $members->getCollection()->modelKeys());
        $options = $archived ? [] : array_keys($this->dashboard->officers($record->id));
        $options[] = AssociationPosition::Member->value;

        return response()->view('member.roster', compact('members', 'today', 'positions', 'filters', 'options', 'archived', 'manageLifecycle') + [
            'association' => $record, 'resolvedMembership' => $membership,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function changeMembership(MembershipLifecycleRequest $request, string $association, string $membership, MembershipLifecycle $lifecycle): RedirectResponse
    {
        $restore = $request->validated('action') === 'restore';
        $lifecycle->change($request->user('web'), $association, $membership, $restore, $request->validated('reason'));

        return redirect()->route('member.associations.roster', $association)
            ->with('status', $restore ? 'Membership restored as Member.' : 'Membership archived.');
    }

    private function currentMembership(Request $request, string $association, AssociationAccountAccess $access): Membership
    {
        $user = $request->user('web');
        abort_unless($user->is_active && $user->hasVerifiedAssociationIdentity(), 403);

        return $access->memberships($user)->where('association_id', $association)->with('association')->firstOrFail();
    }
}
