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

        if ($request->validated('action') === 'restart') {
            return redirect()->route('account.signup')->with('status', 'Previous request cancelled. Verify your association details to start again.');
        }

        return redirect()->route('account.login')->with('status', 'Activation request cancelled.');
    }

    public function resolve(AccountRecoveryRequest $request, string $membership, MembershipClaims $claims): RedirectResponse
    {
        $claims->cancelPending($request->validated(), $request->user('web'), $membership);

        return back(303)->with('status', 'Pending activation cancelled. The membership is unchanged.');
    }
}
