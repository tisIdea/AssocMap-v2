<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountRecoveryRequest;
use App\Services\AssistedRecovery;
use App\Services\MembershipClaims;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class AccountRecoveryController extends Controller
{
    public function show(?string $token = null): Response
    {
        return response()->view('auth.assisted-recovery', compact('token'))->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function send(AccountRecoveryRequest $request, AssistedRecovery $service): RedirectResponse
    {
        $request->session()->put('recovery_sms', $service->sendSms($request->validated('email')));

        return back(303)->with('status', 'If a verified recovery phone is available, check it for a code. Otherwise contact an administrator.');
    }

    public function verify(AccountRecoveryRequest $request, AssistedRecovery $service): RedirectResponse
    {
        $proof = $request->session()->get('recovery_sms');
        if ($proof) {
            $request->session()->increment('recovery_sms.attempts');
        }
        $service->begin($request->validated(), proof: $proof);
        $request->session()->forget('recovery_sms');

        return back(303)->with('status', 'Check your new mailbox to set a password.');
    }

    public function assist(AccountRecoveryRequest $request, AssistedRecovery $service): RedirectResponse
    {
        $service->begin($request->validated(), $request->user('web'));

        return back(303)->with('status', 'The replacement mailbox must be confirmed before the account changes.');
    }

    public function finish(AccountRecoveryRequest $request, string $token, AssistedRecovery $service): RedirectResponse
    {
        $service->finish($token, $request->validated('password'));

        return redirect()->route('account.login')->with('status', 'Mailbox verified and password updated. Existing access restrictions still apply.');
    }

    public function cancelActivation(AccountRecoveryRequest $request, MembershipClaims $claims): RedirectResponse
    {
        $claims->cancelPending($request->validated());
        $request->session()->forget('membership_activation');

        return redirect()->route('account.signup')->with('status', $request->validated('action') === 'restart' ? 'Previous request cancelled. Verify your roster details to start again.' : 'Activation request cancelled.');
    }

    public function resolve(AccountRecoveryRequest $request, string $membership, MembershipClaims $claims): RedirectResponse
    {
        $claims->cancelPending($request->validated(), $request->user('web'), $membership);

        return back(303)->with('status', 'Pending activation cancelled. The membership is unchanged.');
    }
}
