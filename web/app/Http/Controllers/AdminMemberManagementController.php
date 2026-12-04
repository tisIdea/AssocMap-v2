<?php

namespace App\\Http\\Controllers;

use App\\Models\\Membership;
use App\\Models\\User;
use App\\Services\\MembershipContactService;
use App\\Services\\MembershipDemographics;
use Illuminate\\Database\\Eloquent\\Builder;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\View\\View;

class AdminMemberManagementController extends Controller
{
    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '';
        $state = in_array($request->query('state'), ['current', 'ended', 'all'], true) ? $request->query('state') : 'current';

        $memberships = Membership::query()
            ->with(['association:id,name', 'user:id,email'])
            ->when($state === 'current', fn (Builder $query) => $query->whereNull('ended_on'))
            ->when($state === 'ended', fn (Builder $query) => $query->whereNotNull('ended_on'))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereLike('first_name', "%{$search}%")
                        ->orWhereLike('middle_name', "%{$search}%")
                        ->orWhereLike('last_name', "%{$search}%")
                        ->orWhereLike('rsbsa_number', "%{$search}%")
                        ->orWhereLike('fishr_number', "%{$search}%")
                        ->orWhereHas('association', fn (Builder $association) => $association->whereLike('name', "%{$search}%"));
                });
            })
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->paginate(20)->withQueryString();

        $summary = [
            'total' => Membership::count(),
            'current' => Membership::whereNull('ended_on')->count(),
            'ended' => Membership::whereNotNull('ended_on')->count(),
        ];

        return view('admin.members.index', compact('memberships', 'search', 'state', 'summary'));
    }

    public function show(string $membership): View
    {
        $membership = Membership::query()->with(['association:id,name', 'user:id,email'])->findOrFail($membership);

        return view('admin.members.show', [
            'membership' => $membership,
            'limits' => MembershipContactService::LIMITS,
            'sexOptions' => MembershipDemographics::SEX_OPTIONS,
        ]);
    }

    public function update(Request $request, string $membership): RedirectResponse
    {
        $data = $request->validate(
            MembershipContactService::rules() + MembershipDemographics::profileRules(),
            MembershipContactService::MESSAGES,
        );

        DB::transaction(function () use ($request, $membership, $data): void {
            $actor = User::query()->lockForUpdate()->find($request->user('web')->getKey());
            abort_unless($actor?->is_active && $actor->staff_role === 'system_admin', 403);

            $record = Membership::query()->lockForUpdate()->findOrFail($membership);
            $record->forceFill($data)->save();
        }, 3);

        return redirect()->route('admin.members.show', $membership)->with('status', 'Member details updated.');
    }

    public function archive(Request $request, string $membership): RedirectResponse
    {
        DB::transaction(function () use ($request, $membership): void {
            $actor = User::query()->lockForUpdate()->find($request->user('web')->getKey());
            abort_unless($actor?->is_active && $actor->staff_role === 'system_admin', 403);

            $record = Membership::query()->lockForUpdate()->findOrFail($membership);
            if ($record->ended_on === null) {
                $today = now('Asia/Manila')->toDateString();
                $joined = $record->joined_on->toDateString();
                $record->ended_on = $today > $joined ? $today : $record->joined_on->copy()->addDay()->toDateString();
                $record->save();

                DB::table('officer_terms')->where('membership_id', $record->id)
                    ->whereNull('ends_on')->where('starts_on', '<', $record->ended_on)
                    ->update(['ends_on' => $record->ended_on]);
            }
        }, 3);

        return redirect()->route('admin.members.show', $membership)->with('status', 'Membership marked as ended.');
    }

    public function restore(Request $request, string $membership): RedirectResponse
    {
        DB::transaction(function () use ($request, $membership): void {
            $actor = User::query()->lockForUpdate()->find($request->user('web')->getKey());
            abort_unless($actor?->is_active && $actor->staff_role === 'system_admin', 403);

            $record = Membership::query()->lockForUpdate()->findOrFail($membership);
            $record->ended_on = null;
            $record->save();
        }, 3);

        return redirect()->route('admin.members.show', $membership)->with('status', 'Membership restored.');
    }
}
