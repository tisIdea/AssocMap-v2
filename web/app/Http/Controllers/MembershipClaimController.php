<?php

namespace App\Http\Controllers;

use App\Http\Requests\MembershipActivationRequest;
use App\Models\Association;
use App\Models\MembershipClaim;
use App\Services\MembershipClaims;
use App\Services\MembershipDemographics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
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
            'latestEligibleBirthDate' => MembershipDemographics::latestAdultBirthDate(now('Asia/Manila')->toDateString()),
            'activation' => $activation ? [
                'has_email' => $activation['has_roster_email'],
                'has_phone' => $activation['has_roster_phone'],
                'email' => $this->maskRosterEmail($activation['roster_email']),
                'phone' => $activation['roster_phone']
                    ? substr($activation['roster_phone'], 0, 6).'***'.substr($activation['roster_phone'], -4)
                    : null,
                'channel' => $activation['channel'] ?? null,
            ] : null,
            'activationDeliveryFailed' => isset($activation['channel']) && MembershipClaims::deliveryFailed($activation),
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
                'birth_date' => MembershipDemographics::adultBirthDateRules(now('Asia/Manila')->toDateString()),
            ], [
                'birth_date.before_or_equal' => 'You must be at least 18 years old to activate an account.',
            ])));

            return redirect()->route('account.signup');
        }

        $claims->submit($actor, $request->validate($rules + ['email' => ['required', 'string', 'email:rfc', 'max:255']]));

        return redirect()->route('account.signup')->with('status', 'If your details match an eligible roster entry, a verification link will be sent to your email. If it does not arrive, contact your association.');
    }

    public function sendCode(MembershipActivationRequest $request, MembershipClaims $claims): RedirectResponse
    {
        $activation = $this->requireActivation($request);
        $data = $request->validated();
        if (isset($data['password'])) {
            $activation = $this->activationCredentials($activation, $data, $data['channel']);
        }

        $claims->sendActivationCode($activation, $request->ip() ?? '');
        $request->session()->put('membership_activation', $activation);
        if (MembershipClaims::deliveryFailed($activation)) {
            throw ValidationException::withMessages(['activation' => 'Could not send the code. Try again.']);
        }

        return redirect()->route('account.signup')->with('status', 'Code requested. Check your '.($data['channel'] === 'email' ? 'email.' : 'text messages.'));
    }

    public function verifyCode(Request $request, MembershipClaims $claims): RedirectResponse
    {
        $activation = $this->requireActivation($request);
        if (! isset($activation['channel'])) {
            throw ValidationException::withMessages(['activation' => 'Request a verification code first.']);
        }

        $owner = $claims->verifyActivationCode($activation, $request->input('code'));
        $request->session()->forget('membership_activation');
        Auth::guard('web')->login($owner);
        $request->session()->regenerate();

        return redirect()->route('member.index');
    }

    public function requestApproval(MembershipActivationRequest $request, MembershipClaims $claims): RedirectResponse
    {
        $activation = $this->activationCredentials($this->requireActivation($request), $request->validated(), 'manual');
        $claims->requestManualActivation($activation, $request->boolean('contacts_unavailable'));
        $request->session()->forget('membership_activation');

        return redirect()->route('account.login')->with('status', 'Your request was submitted for administrator review. Check the email address you entered for a notification when your account is approved.');
    }

    private function activationCredentials(array $activation, array $data, string $channel): array
    {
        $activation['channel'] = $channel;
        $activation['request_id'] = (string) Str::uuid7();
        $activation['email'] = $channel === 'email' ? $activation['roster_email'] : Str::lower(trim($data['email']));
        $activation['password_hash'] = Hash::make($data['password']);

        return $activation;
    }

    private function maskRosterEmail(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }

        $separator = strrpos($email, '@');
        $local = substr($email, 0, $separator);
        $domain = substr($email, $separator + 1);

        return Str::substr($local, 0, min(2, Str::length($local) - 1)).'***@'.$domain;
    }

    private function activation(Request $request): ?array
    {
        $activation = $request->session()->get('membership_activation');
        if ($activation && (($activation['identity_version'] ?? null) !== 2
            || now()->timestamp - $activation['started_at'] >= 3600)) {
            $request->session()->forget('membership_activation');

            return null;
        }

        return $activation;
    }

    private function requireActivation(Request $request): array
    {
        return $this->activation($request) ?? throw ValidationException::withMessages([
            'activation' => 'Start sign-up again to verify your roster identity.',
        ]);
    }

    public function index(Request $request, MembershipClaims $service): View
    {
        $state = $request->query('state');
        $claims = $service->adminQueueClaims(is_string($state) ? $state : null)
            ->select('membership_claims.id', 'membership_claims.first_name', 'membership_claims.middle_name', 'membership_claims.last_name', 'email', 'review_reason', 'approved_by', 'associations.name as association_name')
            ->orderByDesc('membership_claims.id')->paginate(25)->withQueryString();

        $pendingActivations = $service->pendingActivations()->orderBy('memberships.id')
            ->paginate(25, ['memberships.id', 'membership_activations.stage', 'users.email', 'users.first_name', 'users.last_name', 'associations.name as association_name'], 'activations')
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
