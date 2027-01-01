<?php

namespace App\Http\Controllers;

use App\Http\Requests\MembershipApplicationRequest;
use App\Services\MembershipApplications;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use JsonException;
use League\Flysystem\FilesystemException;

class MembershipApplicationController extends Controller
{
    public function monitor(MembershipApplicationRequest $request, MembershipApplications $applications): Response
    {
        $data = $applications->adminQueue($request->user(), $request->validated());

        return response()->view('admin.applications.index', $data)->header('Cache-Control', 'no-store, private');
    }

    public function monitorDetails(MembershipApplicationRequest $request, string $application, MembershipApplications $applications): Response
    {
        $filters = $request->safe()->except('meetings');
        $data = $applications->adminDetails($request->user(), $application, $filters, (int) $request->validated('meetings', 1));

        return response()->view('admin.applications.show', $data + ['filters' => $filters])
            ->header('Cache-Control', 'no-store, private');
    }

    public function workspace(MembershipApplicationRequest $request, MembershipApplications $applications): Response
    {
        return $this->officerQueue($request, $applications, $request->validated());
    }

    private function officerQueue(Request $request, MembershipApplications $applications, array $filters): Response
    {
        $data = $applications->assignedQueue($request->user('web'), $filters);
        foreach ($data['queue'] as $application) {
            $details = $this->readMetadata($application->encrypted_details);
            unset($application->encrypted_details);
            if (filled($details['barangay'] ?? null) && filled($details['municipality'] ?? null)) {
                $application->residence = $details['barangay'].', '.$details['municipality'];
            }
        }

        return response()->view('memberships.applications', $data + ['role' => 'field_officer', 'attendanceOnly' => false])
            ->header('Cache-Control', 'no-store, private');
    }

    public function index(Request $request, string $association, MembershipApplications $applications): JsonResponse|Response
    {
        $actor = $request->user('web');
        if ($actor->staff_role === 'field_officer' && ! $request->expectsJson()) {
            return $this->officerQueue($request, $applications, ['association' => $association]);
        }
        $queue = $applications->reviewQueue($actor, $association);

        $response = $request->expectsJson() ? response()->json($queue)
            : response()->view('memberships.applications', [
                'queue' => $queue, 'role' => $actor->staff_role, 'attendanceOnly' => false,
            ]);

        return $response->header('Cache-Control', 'no-store, private');
    }

    public function attendance(Request $request, string $association, MembershipApplications $applications): JsonResponse|Response
    {
        $queue = $applications->attendanceQueue($request->user('web'), $association);

        $response = $request->expectsJson() ? response()->json($queue)
            : response()->view('memberships.applications', ['queue' => $queue, 'role' => null, 'attendanceOnly' => true]);

        return $response->header('Cache-Control', 'no-store, private');
    }

    public function setOpen(MembershipApplicationRequest $request, string $association, MembershipApplications $applications): Response|RedirectResponse
    {
        $applications->setOpen($request->user('web'), $association, $request->boolean('open'));

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Applications setting saved.');
    }

    public function trackingNumbers(Request $request, string $application, MembershipApplications $applications): Response
    {
        $data = $applications->officerTrackingNumbers($request->user('web'), $application);

        return response()->view('field-officer.application-tracking-numbers', $data)
            ->header('Cache-Control', 'no-store, private');
    }

    public function review(Request $request, string $application, MembershipApplications $applications): Response
    {
        $record = $applications->fieldOfficerReview($request->user('web'), $application);
        $details = $this->readMetadata($record->encrypted_details);
        $documents = $this->readMetadata($record->encrypted_documents);

        return response()->view('field-officer.application-review', compact('record', 'details', 'documents'))
            ->header('Cache-Control', 'no-store, private');
    }

    private function readMetadata(?string $encrypted): ?array
    {
        if (! $encrypted) {
            return [];
        }

        try {
            $data = json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR);

            return is_array($data) ? $data : null;
        } catch (DecryptException|JsonException) {
            return null;
        }
    }

    public function document(Request $request, string $application, string $document, MembershipApplications $applications): Response
    {
        $record = $applications->fieldOfficerReview($request->user('web'), $application);
        if ($request->query->has('revision')) {
            $revision = $request->query('revision');
            abort_unless(is_string($revision) && ctype_digit($revision), 404);
            $details = $this->readMetadata($record->encrypted_details);
            $file = $details['superseded_documents'][$revision][$document] ?? null;
        } else {
            $file = $this->readMetadata($record->encrypted_documents)[$document] ?? null;
        }
        $mime = $file['mime'] ?? null;
        if (! in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true) || ! is_string($file['path'] ?? null) || $file['path'] === '') {
            return $this->unavailableDocument();
        }

        try {
            $encrypted = Storage::disk(config('filesystems.private_uploads'))->get($file['path']);
            $content = $encrypted ? Crypt::decryptString($encrypted) : null;
        } catch (DecryptException|FilesystemException) {
            return $this->unavailableDocument();
        }
        if (! $content || (new \finfo(FILEINFO_MIME_TYPE))->buffer($content) !== $mime) {
            return $this->unavailableDocument();
        }

        return response($content)->header('Content-Type', $mime)
            ->header('Content-Disposition', $request->boolean('preview') ? 'inline' : 'attachment')
            ->header('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
            ->header('X-Content-Type-Options', 'nosniff')->header('Cache-Control', 'no-store, private');
    }

    private function unavailableDocument(): Response
    {
        return response('This document is unavailable. Return to the application and try again or contact the administrator.', 404)
            ->header('Content-Type', 'text/plain; charset=UTF-8')->header('Cache-Control', 'no-store, private');
    }

    public function verify(MembershipApplicationRequest $request, string $application, MembershipApplications $applications): JsonResponse|RedirectResponse
    {
        $result = $applications->verify($request->user('web'), $application, $request->validated());

        return $request->expectsJson() ? response()->json($result) : redirect()->route('membership-applications.review', $application, 303)
            ->with('status', $result['status'] === 'approved' ? 'Application verified and automatically approved.' : 'Application verified.');
    }

    public function decide(MembershipApplicationRequest $request, string $application, MembershipApplications $applications): JsonResponse|RedirectResponse
    {
        $result = $applications->decide($request->user('web'), $application, $request->validated());

        return $request->expectsJson() ? response()->json($result) : back(303)->with('status', 'Application updated.');
    }
}
