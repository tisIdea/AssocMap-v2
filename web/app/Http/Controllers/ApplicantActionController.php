<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApplicantActionRequest;
use App\Models\MembershipApplication;
use App\Services\ApplicantActions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ApplicantActionController extends Controller
{
    public function show(Request $request, ApplicantActions $actions)
    {
        $grant = $request->session()->get('applicant_access');
        $record = $associationName = null;
        $details = $barangays = [];
        if (($grant['expires'] ?? 0) > now()->timestamp) {
            try {
                $record = $actions->authorized($grant, $grant['version']);
            } catch (HttpException $exception) {
                if ($exception->getStatusCode() !== 409) {
                    throw $exception;
                }
                $request->session()->forget('applicant_access');

                return redirect()->route('applicant.show')->with('status', 'Your application changed. Verify your details again.');
            }
            $associationName = DB::table('associations')->where('id', $record->association_id)->value('name');
            if ($record->status === 'returned') {
                $details = $actions->metadata($record->encrypted_details);
            }
            if (isset($details['municipality_id'])) {
                $barangays = DB::table('barangays')->where('municipality_id', $details['municipality_id'])->orderBy('name')->pluck('name', 'id');
            }
        }

        return response()->view('public.manage-application', compact('grant', 'record', 'details', 'barangays', 'associationName'))->header('Cache-Control', 'private, no-store');
    }

    public function send(ApplicantActionRequest $request, ApplicantActions $actions)
    {
        $request->session()->forget('applicant_access');
        $request->session()->put('applicant_code', $actions->challenge($request->validated()));

        return redirect()->route('applicant.show')->with('status', 'If your details match, check your application email for a code.');
    }

    public function confirm(ApplicantActionRequest $request)
    {
        $session = $request->session();
        $challenge = $session->get('applicant_code');
        if (! $challenge || $challenge['expires'] <= now()->timestamp || $challenge['attempts'] >= 5 ||
            ! Hash::check($request->validated('code'), $challenge['hash']) || ! $challenge['id']) {
            if ($challenge) {
                $session->increment('applicant_code.attempts');
            }
            throw ValidationException::withMessages(['code' => 'Invalid or expired code. Request another code if needed.']);
        }
        $record = MembershipApplication::findOrFail($challenge['id']);
        $session->forget('applicant_code');
        if ($record->revision !== ($challenge['revision'] ?? null) || $record->tracking_access_hash !== ($challenge['receipt'] ?? null)) {
            throw ValidationException::withMessages(['code' => 'Your application changed. Request a new code.']);
        }
        $session->regenerate();
        $session->put('applicant_access', ['id' => $record->id, 'association' => $record->association_id, 'revision' => $record->revision,
            'status' => $record->status, 'version' => (string) Str::uuid(), 'receipt' => $record->tracking_access_hash, 'expires' => now()->addMinutes(10)->timestamp]);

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

        return redirect()->route('applicant.show')->with('status', 'Resubmitted for Field Officer verification. Keep attending qualifying meetings.');
    }
}
