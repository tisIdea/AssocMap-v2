<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountReviewRequest;
use App\Http\Requests\MembershipActivationRequest;
use App\Http\Requests\ReturningMemberRequest;
use App\Models\Association;
use App\Services\AccountReviewQueue;
use App\Services\MembershipClaims;
use App\Services\MembershipDemographics;
use App\Services\MembershipEmailProof;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MembershipClaimController extends Controller
{
    public function roster(ReturningMemberRequest $request, MembershipClaims $claims): JsonResponse
    {
        return response()->json($claims->importedCandidates($request->user(), $request->validated()))
            ->header('Cache-Control', 'no-store, private');
    }

    public function preview(ReturningMemberRequest $request, MembershipClaims $claims): RedirectResponse
    {
        $request->session()->forget('return_review');
        $review = $claims->reviewReturn($request->user(), $request->validated());
        $request->session()->put('return_review', $review);

        return redirect()->route('admin.claims.confirm', [], 303);
    }

    public function confirmReturn(AccountReviewRequest $request): View|RedirectResponse
    {
        $review = $request->session()->get('return_review');
        if (! $review || $review['admin'] !== $request->user()->id) {
            return redirect()->route('admin.claims.index');
        }

        return view('admin.membership-claims.confirm', ['summary' => $review['summary'], 'token' => $review['token']]);
    }

    public function linkReturning(ReturningMemberRequest $request, MembershipClaims $claims): RedirectResponse|JsonResponse
    {
        if ($request->routeIs('admin.claims.return')) {
            $claims->confirmReturn($request->user(), $request->session()->get('return_review'), $request->validated());
            $request->session()->forget('return_review');

            return redirect()->route('admin.claims.index', [], 303)->with('status', 'Membership linked. Existing account restrictions still apply.');
        }
        $claims->returnMember($request->validated(), $request->session()->get('applicant_tracking', []));
        $request->session()->forget(['applicant_tracking', 'applicant_code', 'applicant_access']);
        $request->session()->regenerate(true);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Membership linked. Existing account restrictions still apply.']);
        }

        return redirect()->route('public.application.tracking', [], 303)->with('status', 'Membership linked. Existing account restrictions still apply.');
    }

    public function create(Request $request): View
    {
        $activation = $this->activation($request);

        return view('auth.member-signup', [
            'associations' => Association::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'name']),
            'actor' => $request->user('web'),
            'latestEligibleBirthDate' => MembershipDemographics::latestAdultBirthDate(now('Asia/Manila')->toDateString()),
            'activation' => $activation ? [
                'has_email' => $activation['has_roster_email'],
                'email' => $this->maskRosterEmail($activation['roster_email']),
                'email_conflict' => $activation['email_conflict'] ?? false,
                'can_use_fishr' => $activation['can_use_fishr'] ?? false,
                'fishr_verified' => isset($activation['fishr_proof']),
                'destination' => $this->maskRosterEmail($activation['email'] ?? null),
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
            $this->clearActivation($request, $claims);
            $details = $request->validate($rules + [
                'suffix' => ['nullable', 'string', 'max:30'],
                'other_suffix' => ['exclude_unless:suffix,Other', 'required', 'string', 'max:30'],
                'birth_date' => MembershipDemographics::adultBirthDateRules(now('Asia/Manila')->toDateString()),
            ], [
                'birth_date.before_or_equal' => 'You must be at least 18 years old to activate an account.',
            ]);
            if (isset($details['other_suffix'])) {
                $details['suffix'] = $details['other_suffix'];
                unset($details['other_suffix']);
            }
            $request->session()->put('membership_activation', $claims->matchActivation($details));

            return redirect()->route('account.signup');
        }

        $claims->submit($actor, $request->validate($rules + ['email' => ['required', 'string', 'email:rfc', 'max:255']]));

        return redirect()->route('account.signup')->with('status', 'If your details match an eligible roster entry, a verification link will be sent to your email. If it does not arrive, contact your association.');
    }

    public function verifyFishR(MembershipActivationRequest $request, MembershipClaims $claims): RedirectResponse
    {
        $proof = $claims->verifyFishR($this->requireActivation($request), $request->validated('activation_fishr'));
        $request->session()->put('membership_activation.fishr_proof', $proof);

        return redirect()->route('account.signup');
    }

    public function restart(Request $request, MembershipClaims $claims): RedirectResponse
    {
        $this->clearActivation($request, $claims);

        return redirect()->route('account.signup');
    }

    private function clearActivation(Request $request, MembershipClaims $claims): void
    {
        $claims->restartActivation($request->session()->get('membership_activation'));
        $request->session()->forget(['membership_activation', MembershipEmailProof::REPLACEMENT]);
    }

    public function sendCode(MembershipActivationRequest $request, MembershipClaims $claims): RedirectResponse
    {
        $activation = $this->requireActivation($request);
        $data = $request->validated();
        if (isset($data['password'])) {
            $activation = $this->activationCredentials($activation, $data, 'email');
        }

        $claims->sendActivationCode($activation, $request->ip() ?? '');
        $request->session()->put('membership_activation', $activation);
        if (MembershipClaims::deliveryFailed($activation)) {
            throw ValidationException::withMessages(['activation' => 'Could not send the code. Try again.']);
        }

        return redirect()->route('account.signup');
    }

    public function verifyCode(Request $request, MembershipClaims $claims): RedirectResponse
    {
        $activation = $this->requireActivation($request);
        if (! isset($activation['channel'])) {
            throw ValidationException::withMessages(['activation' => 'Request a verification code first.']);
        }

        $owner = $claims->verifyActivationCode($activation, $request->input('code'));
        $request->session()->forget(['membership_activation', MembershipEmailProof::REPLACEMENT]);
        Auth::guard('web')->login($owner);
        $request->session()->regenerate();

        return redirect()->route('member.index');
    }

    public function requestApproval(MembershipActivationRequest $request, MembershipClaims $claims, MembershipEmailProof $proof): RedirectResponse
    {
        $match = $this->requireActivation($request);
        $proof->requireVerified(MembershipEmailProof::REPLACEMENT, $match['request_id'], $request->validated('email'));
        $activation = $this->activationCredentials($match, $request->validated(), 'manual');
        $claims->requestManualActivation($activation, $request->boolean('contacts_unavailable'));
        $request->session()->forget(['membership_activation', MembershipEmailProof::REPLACEMENT]);

        return redirect()->route('account.login')->with('status', 'Your request was submitted for administrator review. Check the email address you entered for a notification when your account is approved.');
    }

    private function activationCredentials(array $activation, array $data, string $channel): array
    {
        $activation['channel'] = $channel;
        $activation['request_id'] = (string) Str::uuid7();
        $activation['email'] = $channel === 'email' && ! isset($activation['fishr_proof'])
            ? $activation['roster_email'] : Str::lower(trim($data['email']));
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
            || (isset($activation['channel']) && $activation['channel'] !== 'email')
            || now()->timestamp - $activation['started_at'] >= 3600)) {
            $request->session()->forget(['membership_activation', MembershipEmailProof::REPLACEMENT]);

            return null;
        }

        return $activation;
    }

    private function requireActivation(Request $request): array
    {
        return $this->activation($request) ?? throw ValidationException::withMessages([
            'activation' => 'Start sign-up again to verify your association identity.',
        ]);
    }

    public function index(AccountReviewRequest $request, AccountReviewQueue $queue): View
    {
        return view('admin.membership-claims.index', $queue->page($request->filters()) + [
            'destinations' => Association::query()->visibleTo($request->user())->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function decideActivation(AccountReviewRequest $request, string $membership, MembershipClaims $claims): RedirectResponse|Response
    {
        $approve = $request->routeIs('admin.claims.activations.approve');
        try {
            $claims->reviewActivation($request->user(), $membership, $approve, $request->validated('request_id'));
        } catch (ModelNotFoundException|HttpException $error) {
            return $this->unavailable($error);
        }

        return redirect()->route('admin.claims.index', $request->filters())->with('status', $approve ? 'Sign-up approved.' : 'Sign-up rejected.');
    }

    public function review(AccountReviewRequest $request, string $claim, MembershipClaims $claims): View|Response
    {
        try {
            $claim = $claims->pendingClaim($claim);
        } catch (ModelNotFoundException $error) {
            return $this->unavailable($error);
        }

        return view('admin.membership-claims.review', [
            'claim' => $claim, 'candidates' => $claims->eligibleCandidates($claim), 'filters' => $request->filters(),
        ]);
    }

    public function approve(AccountReviewRequest $request, string $claim, MembershipClaims $claims): RedirectResponse|Response
    {
        try {
            $claims->approve($request->user(), $claim, $request->safe()->only(['membership_id', 'email']));
        } catch (ModelNotFoundException|HttpException $error) {
            return $this->unavailable($error);
        }

        return redirect()->route('admin.claims.index', $request->filters())->with('status', 'Claim approved. A verification email was requested.');
    }

    private function unavailable(ModelNotFoundException|HttpException $error): Response
    {
        $status = $error instanceof HttpException ? $error->getStatusCode() : 404;
        if (! in_array($status, [404, 409], true)) {
            throw $error;
        }

        return response()->view('admin.membership-claims.unavailable', [], $status);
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
