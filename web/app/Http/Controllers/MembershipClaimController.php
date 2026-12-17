<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Models\User;
use App\Services\AccountPasswords;
use App\Services\MembershipClaims;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MembershipClaimController extends Controller
{
    public function create(Request $request): View
    {
        return view('auth.member-signup', [
            'associations' => Association::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'name']),
            'actor' => $request->user('web'),
        ]);
    }

    public function store(Request $request, MembershipClaims $claims): RedirectResponse
    {
        $data = $request->validate([
            'association_id' => ['required', 'integer', 'min:1'],
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
        ]);
        $claims->submit($request->user('web'), $data);

        return redirect()->route('account.signup')->with('status', 'If your details match an eligible roster entry, a verification link will be sent to your email. If it does not arrive, contact your association.');
    }

    public function index(Request $request): View
    {
        $state = $request->query('state');
        $claims = DB::table('membership_claims')->join('associations', 'associations.id', '=', 'membership_claims.association_id')
            ->whereNull('completed_at')->whereNull('associations.archived_at')
            ->where('membership_claims.review_reason', '<>', 'Automatic roster match')
            ->when($state === 'needs-review', fn ($claims) => $claims->whereNull('approved_by'))
            ->when($state === 'awaiting-confirmation', fn ($claims) => $claims->whereNotNull('approved_by'))
            ->select('membership_claims.id', 'full_name', 'email', 'review_reason', 'approved_by', 'associations.name as association_name')
            ->orderByDesc('membership_claims.id')->paginate(25)->withQueryString();

        return view('admin.membership-claims.index', compact('claims', 'state'));
    }

    public function review(string $claim, MembershipClaims $claims): View
    {
        $claim = DB::table('membership_claims')->whereNull('completed_at')->where('id', $claim)->firstOrFail();
        $candidates = $claims->matchingMembers($claim->association_id, $claim->full_name)->whereNull('user_id')->orderBy('id')->get();

        return view('admin.membership-claims.review', compact('claim', 'candidates'));
    }

    public function approve(Request $request, string $claim, MembershipClaims $claims): RedirectResponse
    {
        $data = $request->validate([
            'membership_id' => ['required', 'integer', 'min:1'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
        ]);
        $claims->approve($request->user('web'), $claim, $data);

        return redirect()->route('admin.claims.index')->with('status', 'Claim approved. A verification email was requested.');
    }

    public function confirm(Request $request, string $token, MembershipClaims $claims): Response
    {
        $claim = $claims->valid($token)->first();
        if (! $claim) {
            return response()->view('auth.claim-unavailable', status: 404)
                ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
        }
        $signedIn = $request->user('web') !== null;
        $needsLogin = ! $signedIn && ($claim->requested_by || User::query()->whereRaw('LOWER(email) = ?', [$claim->email])->exists());

        return response()->view('auth.confirm-membership', compact('token', 'signedIn', 'needsLogin') + ['claimEmail' => $claim->email])
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function complete(Request $request, string $token, MembershipClaims $claims): RedirectResponse
    {
        $actor = $request->user('web');
        $data = $actor ? [] : $request->validate(['password' => AccountPasswords::rules()]);
        $claims->complete($token, $actor, $data['password'] ?? null);

        $status = $actor ? 'Membership confirmed.' : 'Password saved. Sign in with your verified email to open your member workspace.';

        return redirect()->route($actor ? 'member.index' : 'account.login')->with('status', $status);
    }
}
