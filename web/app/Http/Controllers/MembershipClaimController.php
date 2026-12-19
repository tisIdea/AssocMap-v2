<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Models\MembershipClaim;
use App\Services\AccountPasswords;
use App\Services\MembershipClaims;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MembershipClaimController extends Controller
{
    public function create(Request $request): View
    {
        $activation = $this->activation($request);

        return view('auth.member-signup', [
            'associations' => Association::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'name']),
            'actor' => $request->user('web'),
            'activation' => $activation,
            'activationDeliveryFailed' => isset($activation['stage']) && MembershipClaims::deliveryFailed($activation),
        ]);
    }

    public function store(Request $request, MembershipClaims $claims): RedirectResponse
    {
        $rules = [
            'association_id' => ['required', 'uuid'],
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
        ];
        $actor = $request->user('web');
        if (! $actor) {
            $request->session()->forget('membership_activation');
            $request->session()->put('membership_activation', $claims->matchActivation($request->validate($rules + [
                'suffix' => ['nullable', 'string', 'max:30'],
                'birth_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            ])));

            return redirect()->route('account.signup');
        }

        $claims->submit($actor, $request->validate($rules + ['email' => ['required', 'string', 'email:rfc', 'max:255']]));

        return redirect()->route('account.signup')->with('status', 'If your details match an eligible roster entry, a verification link will be sent to your email. If it does not arrive, contact your association.');
    }

    public function sendCode(Request $request, MembershipClaims $claims): RedirectResponse
    {
        $activation = $this->requireActivation($request);
        if (! isset($activation['stage'])) {
            $data = $request->validate([
                'email' => ['required', 'string', 'email:rfc', 'max:255'],
                'password' => AccountPasswords::rules(),
            ]);
            $activation['email'] = Str::lower(trim($data['email']));
            $activation['password_hash'] = Hash::make($data['password']);
            $activation['stage'] = 'new';
            $request->session()->put('membership_activation', $activation);
        }

        $claims->sendActivationCode($activation, $request->ip() ?? '');
        $request->session()->put('membership_activation.code_requested', true);

        return redirect()->route('account.signup')->with('status', 'If the code can be delivered, it will arrive by email.');
    }

    public function verifyCode(Request $request, MembershipClaims $claims): RedirectResponse
    {
        $activation = $this->activation($request);
        if (! isset($activation['stage'])) {
            Log::info('Membership activation verification_failed', ['membership_id' => $activation['membership_id'] ?? null]);
            throw ValidationException::withMessages(['activation' => 'Start sign-up again to verify your email.']);
        }
        $outcome = $claims->verifyActivationCode($activation, $request->input('code'));
        if ($outcome === 'roster') {
            $request->session()->put('membership_activation.stage', 'roster');
            $request->session()->forget('membership_activation.code_requested');

            return redirect()->route('account.signup')->with('status', 'Sign-up email verified. Request a code for your roster email.');
        }

        $request->session()->forget('membership_activation');

        return redirect()->route('account.login')->with('status', $outcome === 'pending'
            ? 'Email verified. Your account is awaiting administrator approval.'
            : 'Email verified. You can now sign in.');
    }

    private function activation(Request $request): ?array
    {
        $activation = $request->session()->get('membership_activation');
        if ($activation && (($activation['identity_version'] ?? null) !== 1
            || now()->timestamp - $activation['started_at'] >= 3600)) {
            $request->session()->forget('membership_activation');

            return null;
        }

        return $activation;
    }

    private function requireActivation(Request $request): array
    {
        return $this->activation($request) ?? throw ValidationException::withMessages([
            'activation' => 'Start sign-up again to verify your email.',
        ]);
    }

    public function index(Request $request, MembershipClaims $service): View
    {
        $state = $request->query('state');
        $claims = MembershipClaim::query()->join('associations', 'associations.id', '=', 'membership_claims.association_id')
            ->whereNull('completed_at')->whereNull('associations.archived_at')
            ->where('membership_claims.review_reason', '<>', 'Automatic roster match')
            ->when($state === 'needs-review', fn ($claims) => $claims->whereNull('approved_by'))
            ->when($state === 'awaiting-confirmation', fn ($claims) => $claims->whereNotNull('approved_by'))
            ->select('membership_claims.id', 'membership_claims.first_name', 'membership_claims.middle_name', 'membership_claims.last_name', 'email', 'review_reason', 'approved_by', 'associations.name as association_name')
            ->orderByDesc('membership_claims.id')->paginate(25)->withQueryString();

        $pendingActivations = $service->pendingActivations()->orderBy('memberships.id')
            ->paginate(25, ['memberships.id', 'users.email', 'users.first_name', 'users.last_name', 'associations.name as association_name'], 'activations')
            ->withQueryString();

        return view('admin.membership-claims.index', compact('claims', 'state', 'pendingActivations'));
    }

    public function approveActivation(Request $request, string $membership, MembershipClaims $claims): RedirectResponse
    {
        $claims->reviewActivation($request->user('web'), $membership, approve: true);

        return redirect()->route('admin.claims.index')->with('status', 'Sign-up approved.');
    }

    public function rejectActivation(Request $request, string $membership, MembershipClaims $claims): RedirectResponse
    {
        $claims->reviewActivation($request->user('web'), $membership, approve: false);

        return redirect()->route('admin.claims.index')->with('status', 'Sign-up rejected.');
    }

    public function review(string $claim, MembershipClaims $claims): View
    {
        $claim = MembershipClaim::query()->whereNull('completed_at')->findOrFail($claim);
        $candidates = $claims->matchingMembers($claim->association_id, $claim->only(['first_name', 'middle_name', 'last_name']))->whereNull('user_id')->orderBy('id')->get();

        return view('admin.membership-claims.review', compact('claim', 'candidates'));
    }

    public function approve(Request $request, string $claim, MembershipClaims $claims): RedirectResponse
    {
        $data = $request->validate([
            'membership_id' => ['required', 'uuid'],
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
        $needsLogin = $request->user('web') === null;

        return response()->view('auth.confirm-membership', compact('token', 'needsLogin'))
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function complete(Request $request, string $token, MembershipClaims $claims): RedirectResponse
    {
        $actor = $request->user('web');
        abort_unless($actor, 403);
        $claims->complete($token, $actor);

        return redirect()->route('member.index')->with('status', 'Membership confirmed.');
    }
}
