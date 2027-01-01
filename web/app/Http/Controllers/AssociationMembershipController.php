<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\AssociationRole;
use App\Models\OfficerTerm;
use App\Services\AssociationAccountAccess;
use App\Services\AssociationWorkflowAccess;
use App\Services\MembershipContactService;
use App\Services\MembershipDemographics;
use App\Services\RosterMailboxes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AssociationMembershipController extends Controller
{
    public function __construct(private AssociationWorkflowAccess $access, private AssociationAccountAccess $accounts) {}

    public function index(Request $request, string $association): Response|RedirectResponse
    {
        $fieldOfficer = $request->routeIs('field-officer.associations.members.*');
        $association = $this->findAssociation($request, $association);
        $actor = $request->user('web');
        $associations = Association::query()->whereNull('archived_at')
            ->when($fieldOfficer, fn (Builder $query) => $query->whereIn(
                'id', $this->access->currentAssignments($actor)->select('association_id'),
            ))
            ->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 100) : '';
        $status = $request->query('status');
        $status = in_array($status, ['active', 'ended'], true) ? $status : '';
        $joinedThisMonth = $request->query('joined_this_month') === '1';
        $sortOptions = [
            'name' => 'Last name A–Z',
            'name-desc' => 'Last name Z–A',
            'role' => 'Role A–Z',
            'newest' => 'Newest joined',
            'oldest' => 'Oldest joined',
        ];
        $sort = $request->query('sort');
        $sort = is_string($sort) && isset($sortOptions[$sort]) ? $sort : 'name';
        $filters = array_filter(['q' => $search, 'status' => $status, 'joined_this_month' => $joinedThisMonth ? '1' : '',
            'sort' => $sort === 'name' ? '' : $sort],
            fn (string $value) => $value !== '');

        $selected = $request->query('association_id');
        if (is_string($selected) && $selected !== (string) $association->id) {
            $target = $associations->first(fn (Association $option) => (string) $option->id === $selected);
            abort_if($target === null, 404);

            return redirect()->route(
                $fieldOfficer ? 'field-officer.associations.members.index' : 'admin.associations.members.index',
                [$target, ...$filters],
            );
        }

        $now = now('Asia/Manila');
        $today = $now->toDateString();
        $association->loadCount([
            'memberships as active_memberships_count' => fn (Builder $query) => $query->currentOn($today),
            'memberships as ended_memberships_count' => fn (Builder $query) => $query->where(fn (Builder $ended) => $ended->where('ended_on', '<=', $today)->orWhereNotNull('archived_on')),
        ]);

        $members = $association->memberships()
            ->forStaffRoster()
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->matchingRosterName($search)->orWhereLike('rsbsa_number', "%{$search}%");
            }))
            ->when($status === 'active', fn (Builder $query) => $query->currentOn($today))
            ->when($status === 'ended', fn (Builder $query) => $query->where(fn (Builder $ended) => $ended->where('ended_on', '<=', $today)->orWhereNotNull('archived_on')))
            ->when($joinedThisMonth, fn (Builder $query) => $query
                ->whereBetween('joined_on', [$now->copy()->startOfMonth()->toDateString(), $today]));

        match ($sort) {
            'newest' => $members->orderByDesc('joined_on'),
            'oldest' => $members->orderBy('joined_on'),
            'role' => $this->orderByRosterRole($members->getQuery(), $association, $today),
            default => null,
        };
        $nameDirection = $sort === 'name-desc' ? 'desc' : 'asc';
        $memberships = $members->orderBy('last_name', $nameDirection)->orderBy('first_name', $nameDirection)
            ->orderBy('id')->paginate(25)->appends($filters);
        $roles = $this->accounts->rosterLabels($association->id, $memberships->getCollection()->modelKeys());
        $accountStatuses = $this->accounts->rosterAccountStatuses($memberships->getCollection());

        return response()->view('admin.associations.members.index', compact(
            'association', 'associations', 'memberships', 'fieldOfficer', 'search', 'status', 'joinedThisMonth', 'sort', 'sortOptions', 'roles', 'accountStatuses', 'today',
        ))->header('Cache-Control', 'no-store, private');
    }

    public function edit(Request $request, string $association, string $membership): Response
    {
        $association = $this->findAssociation($request, $association);
        $membership = $association->memberships()->findOrFail($membership);
        $today = now('Asia/Manila')->toDateString();

        return response()->view('admin.associations.members.edit', [
            'association' => $association,
            'membership' => $membership,
            'fieldOfficer' => $request->routeIs('field-officer.associations.members.*'),
            'limits' => MembershipContactService::LIMITS,
            'emailWarning' => RosterMailboxes::conflicts($membership, $membership->contact_email),
            'sexOptions' => MembershipDemographics::SEX_OPTIONS,
            'today' => $today,
            'roles' => $this->accounts->rosterLabels($association->id, [$membership->id]),
        ])->header('Cache-Control', 'no-store, private');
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

    private function orderByRosterRole(Builder $members, Association $association, string $today): void
    {
        $role = OfficerTerm::query()->currentOn($today)
            ->where('association_id', $association->id)->whereColumn('membership_id', 'memberships.id')
            ->whereHas('membership', fn (Builder $query) => $query->currentOn($today))
            ->orderBy('position')->select('position')->limit(1);

        $lookup = AssociationRole::query()->select('code')->whereColumn('association_roles.id', 'memberships.association_role_id');
        $member = AssociationPosition::Member->value;
        $members->orderByRaw("CASE WHEN memberships.association_role_set OR ({$lookup->toSql()}) <> ?
            THEN ({$lookup->toSql()}) ELSE COALESCE(({$role->toSql()}), ?) END", [$member, ...$role->getBindings(), $member]);
    }
}
