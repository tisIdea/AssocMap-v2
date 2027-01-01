<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApplicantActionRequest;
use App\Models\MembershipApplication;
use App\Services\ApplicantActions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ApplicantActionController extends Controller
{
    public function show(Request $request, ApplicantActions $actions)
    {
        $session = $request->session();
        $recover = $request->routeIs('applicant.recover');
        $grant = $recover ? null : $session->get('applicant_access');
        $challenge = $recover ? null : $session->get('applicant_code');
        $record = $associationName = null;
        $details = $barangays = [];
        if ($challenge && ! isset($challenge['version'], $challenge['action'])) {
            $session->forget('applicant_code');
            $challenge = null;
        }
        if ($grant && (! isset($grant['action'], $grant['mailbox']) || $grant['expires'] <= now()->timestamp)) {
            $session->forget('applicant_access');

            return redirect()->route('public.application.tracking')->with('status', 'Verification expired. Please start again.');
        }
        if ($grant) {
            try {
                $record = $actions->authorized($grant, $grant['version']);
            } catch (HttpException $exception) {
                if ($exception->getStatusCode() !== 409) {
                    throw $exception;
                }
                $session->forget('applicant_access');

                return redirect()->route('applicant.show')->with('status', 'Your application changed. Verify your details again.');
            }
            $associationName = DB::table('associations')->where('id', $record->association_id)->value('name');
            if ($grant['action'] === 'correct') {
                $details = $actions->metadata($record->encrypted_details);
            }
            if (isset($details['municipality_id'])) {
                $barangays = DB::table('barangays')->where('municipality_id', $details['municipality_id'])->orderBy('name')->pluck('name', 'id');
            }
        }

        return response()->view('public.manage-application', compact('grant', 'challenge', 'record', 'details', 'barangays', 'associationName'))->header('Cache-Control', 'private, no-store');
    }

    public function send(ApplicantActionRequest $request, ApplicantActions $actions)
    {
        $session = $request->session();
        $data = $request->validated();
        $context = $session->get('applicant_tracking', []);
        if (isset($data['action'])) {
            abort_unless(in_array($data['action'], $context['actions'] ?? [], true), 403);
        }
        $challenge = $actions->challenge($data, $context);
        $session->forget(['applicant_access', 'applicant_tracking']);
        $session->put('applicant_code', $challenge);

        return redirect()->route('applicant.show', [], 303);
    }

    public function resend(ApplicantActionRequest $request, ApplicantActions $actions)
    {
        $session = $request->session();
        $session->put('applicant_code', $actions->resend($session->get('applicant_code', []), $request->validated('version')));

        return redirect()->route('applicant.show', [], 303)->with('status', 'If the details match, use the newest code sent to your registered email.');
    }

    public function cancel(ApplicantActionRequest $request)
    {
        $session = $request->session();
        $proof = $session->get('applicant_code') ?? $session->get('applicant_access');
        abort_unless(($proof['version'] ?? null) === $request->validated('version'), 403);
        $session->forget(['applicant_code', 'applicant_access', 'applicant_tracking']);

        return redirect()->route('public.application.tracking', [], 303)->with('status', 'Cancelled. Your application is unchanged.');
    }

    public function confirm(ApplicantActionRequest $request, ApplicantActions $actions)
    {
        $session = $request->session();
        $challenge = $session->get('applicant_code');
        if (($challenge['version'] ?? null) !== $request->validated('version')) {
            throw ValidationException::withMessages(['code' => 'Request a new code and try again.']);
        }
        if ($challenge['expires'] <= now()->timestamp || $challenge['attempts'] >= 5 ||
            ! Hash::check($request->validated('code'), $challenge['hash']) || ! $challenge['id']) {
            $session->put('applicant_code.attempts', $session->get('applicant_code.attempts', 0) + 1);
            throw ValidationException::withMessages(['code' => 'Invalid or expired code. Request another code if needed.']);
        }
        $record = MembershipApplication::findOrFail($challenge['id']);
        $session->forget('applicant_code');
        if (! $actions->matches($record, $challenge)) {
            throw ValidationException::withMessages(['code' => 'Your application changed. Request a new code.']);
        }
        $session->regenerate(true);
        $session->put('applicant_access', $actions->context($record) + ['action' => $challenge['action']]);

        return redirect()->route('applicant.show');
    }

    public function act(ApplicantActionRequest $request, ApplicantActions $actions)
    {
        $receipt = $actions->act($request->session()->get('applicant_access', []), $request->validated());
        $request->session()->forget('applicant_access');

        return response()->view('public.manage-application', ['finished' => true, 'receipt' => $receipt])->header('Cache-Control', 'private, no-store');
    }

    public function correct(ApplicantActionRequest $request, ApplicantActions $actions)
    {
        $actions->correct($request->session()->get('applicant_access', []), $request->validated(), $request->allFiles());
        $request->session()->forget('applicant_access');

        return redirect()->route('public.application.tracking', [], 303)->with('status', 'Resubmitted for Field Officer verification. Keep attending qualifying meetings.');
    }
}
