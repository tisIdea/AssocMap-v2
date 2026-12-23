<?php

namespace App\Http\Controllers;

use App\Http\Requests\MembershipApplicationRequest;
use App\Services\MembershipApplications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

class MembershipApplicationController extends Controller
{
    public function index(Request $request, string $association, MembershipApplications $applications): JsonResponse|Response
    {
        $actor = $request->user('web');
        $queue = $applications->reviewQueue($actor, $association);

        $response = $request->expectsJson() ? response()->json($queue)
            : response()->view('memberships.applications', [
                'queue' => $queue, 'role' => $actor->staff_role, 'canDecide' => $actor->staff_role === null,
            ]);

        return $response->header('Cache-Control', 'no-store, private');
    }

    public function attendance(Request $request, string $association, MembershipApplications $applications): JsonResponse|Response
    {
        $queue = $applications->attendanceQueue($request->user('web'), $association);

        $response = $request->expectsJson() ? response()->json($queue)
            : response()->view('memberships.applications', ['queue' => $queue, 'role' => null, 'canDecide' => false]);

        return $response->header('Cache-Control', 'no-store, private');
    }

    public function setOpen(MembershipApplicationRequest $request, string $association, MembershipApplications $applications): Response|RedirectResponse
    {
        $applications->setOpen($request->user('web'), $association, $request->boolean('open'));

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Applications setting saved.');
    }

    public function review(Request $request, string $application, MembershipApplications $applications): Response
    {
        $record = $applications->fieldOfficerReview($request->user('web'), $application);
        $details = $record->encrypted_details ? json_decode(Crypt::decryptString($record->encrypted_details), true, 512, JSON_THROW_ON_ERROR) : [];
        $documents = $record->encrypted_documents ? json_decode(Crypt::decryptString($record->encrypted_documents), true, 512, JSON_THROW_ON_ERROR) : [];

        return response()->view('field-officer.application-review', compact('record', 'details', 'documents'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function document(Request $request, string $application, string $document, MembershipApplications $applications): Response
    {
        $record = $applications->fieldOfficerReview($request->user('web'), $application);
        abort_unless($record->encrypted_documents, 404);
        $documents = json_decode(Crypt::decryptString($record->encrypted_documents), true, 512, JSON_THROW_ON_ERROR);
        $file = $documents[(int) $document] ?? null;
        abort_unless($file && in_array($file['mime'] ?? '', ['image/jpeg', 'image/png', 'application/pdf'], true), 404);
        abort_unless(Storage::disk(config('filesystems.private_uploads'))->exists($file['path']), 404);

        return response(Crypt::decryptString(Storage::disk(config('filesystems.private_uploads'))->get($file['path'])))
            ->header('Content-Type', $file['mime'])->header('Content-Disposition', 'attachment')
            ->header('X-Content-Type-Options', 'nosniff')->header('Cache-Control', 'no-store, private');
    }

    public function verify(MembershipApplicationRequest $request, string $application, MembershipApplications $applications): JsonResponse|RedirectResponse
    {
        $result = $applications->verify($request->user('web'), $application, $request->validated());

        return $request->expectsJson() ? response()->json($result) : back(303)->with('status', 'Application updated.');
    }

    public function decide(MembershipApplicationRequest $request, string $application, MembershipApplications $applications): JsonResponse|RedirectResponse
    {
        $result = $applications->decide($request->user('web'), $application, $request->validated());

        return $request->expectsJson() ? response()->json($result) : back(303)->with('status', 'Application updated.');
    }
}
