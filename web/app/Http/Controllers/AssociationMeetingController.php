<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssociationMeetingRequest;
use App\Services\AssociationAccountAccess;
use App\Services\AssociationMeetingReference;
use App\Services\AssociationMeetings;
use App\Services\AssociationWorkflowAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AssociationMeetingController extends Controller
{
    public function index(Request $request, string $association, AssociationWorkflowAccess $access, AssociationAccountAccess $accounts, AssociationMeetings $workflow): View
    {
        $data = DB::transaction(function () use ($request, $association, $access, $accounts, $workflow): array {
            $actor = $access->lockActor($request->user('web'), null, 'system_admin');
            $association = $access->lockAssociation($association);
            $isAdmin = $actor->staff_role === 'system_admin';
            if (! $isAdmin) {
                $access->requireOfficer($actor, $association->id, 'secretary', 'president', 'vice_president');
            }
            $canSchedule = ! $isAdmin && $accounts->canActAs($actor, $association->id, 'president');
            $canRecordAttendance = ! $isAdmin && $accounts->canActAs($actor, $association->id, 'secretary');
            $canSubstitute = ! $isAdmin && ! $canRecordAttendance;
            $meetings = DB::table('association_meetings')->where('association_id', $association->id)
                ->orderByDesc('starts_at')->orderByDesc('id')->paginate(15);

            $selected = null;
            $members = $applicants = $attendance = collect();
            $attendanceLocked = $attendanceLate = $meetingStarted = false;
            $secretaryRecordedPresent = false;
            $submittedBy = $finalizedBy = null;
            if ($request->filled('meeting')) {
                $id = $request->validate(['meeting' => ['required', 'regex:/\A(?:[0-9]+|[0-9a-fA-F-]{36})\z/']])['meeting'];
                $selected = DB::table('association_meetings')->where('association_id', $association->id)->where('id', $id)->firstOrFail();
                [$eligibleMembers, $eligibleApplicants] = $workflow->attendeeQueries($selected);
                $qrSession = DB::table('qr_attendance_sessions')->where('meeting_id', $selected->id)->first();
                $attendance = DB::table('meeting_attendance')->where('meeting_id', $selected->id)->get()->map(function ($entry) {
                    $entry->present ??= true;

                    return $entry;
                });
                if ($qrSession?->closed_at && ! Schema::hasColumn('meeting_attendance', 'present')) {
                    $attendance = DB::table('qr_attendance_roster')->where('session_id', $qrSession->id)->get()->map(function ($row) {
                        return (object) ['application_id' => $row->application_id, 'membership_id' => null, 'present' => (bool) $row->checked_in_at];
                    });
                }
                $attendanceLocked = ($selected->attendance_submitted_at ?? null) !== null || $attendance->isNotEmpty() || (bool) $qrSession?->closed_at;
                $secretaryRecordedPresent = $attendance->whereIn('membership_id', $workflow->secretaryIdsAtMeeting($selected))
                    ->contains(fn ($entry) => (bool) $entry->present);
                $memberRows = $attendance->pluck('membership_id')->filter();
                $applicantRows = $attendance->pluck('application_id')->filter();
                if ($selected->qualifies_for_membership || $attendanceLocked) {
                    $members = ($attendanceLocked ? DB::table('memberships')->whereIn('id', $memberRows) : $eligibleMembers)
                        ->orderBy('last_name')->orderBy('id')->get(['id', 'first_name', 'last_name']);
                    $applicants = ($attendanceLocked ? DB::table('membership_applications')->whereIn('id', $applicantRows) : $eligibleApplicants)
                        ->orderBy('last_name')->orderBy('id')->get(['id', 'first_name', 'last_name']);
                }
                $attendanceLate = $workflow->attendanceIsLate($selected);
                $meetingStarted = $workflow->meetingHasStarted($selected);
                $submittedBy = DB::table('users')->where('id', $selected->attendance_submitted_by ?? $qrSession?->closed_by)->first(['first_name', 'last_name']);
                $finalizedBy = DB::table('users')->where('id', $selected->finalized_by)->first(['first_name', 'last_name']);
            }

            $qrSession ??= null;

            return compact('association', 'meetings', 'selected', 'members', 'applicants', 'attendance', 'qrSession',
                'canSchedule', 'canRecordAttendance', 'canSubstitute', 'isAdmin', 'attendanceLocked', 'attendanceLate', 'meetingStarted',
                'submittedBy', 'finalizedBy', 'secretaryRecordedPresent');
        }, 3);

        return view('member.meetings', $data);
    }

    public function schedule(AssociationMeetingRequest $request, string $association, AssociationMeetings $meetings): JsonResponse|RedirectResponse
    {
        $id = $meetings->schedule($request->user('web'), $association, $request->validated());

        return $request->expectsJson() ? response()->json(['id' => $id], 201) : back(303)->with('status', 'Meeting scheduled.');
    }

    public function attendance(AssociationMeetingRequest $request, string $association, string $meeting, AssociationMeetings $meetings): Response|RedirectResponse
    {
        $meetings->setAttendance($request->user('web'), new AssociationMeetingReference($association, $meeting), $request->validated());

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Attendance submitted and locked.');
    }

    public function decide(AssociationMeetingRequest $request, string $association, string $meeting, AssociationMeetings $meetings): Response|RedirectResponse
    {
        $meetings->decide($request->user('web'), new AssociationMeetingReference($association, $meeting),
            $request->validated('status'), $request->validated('substitution_reason'));

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Meeting status updated.');
    }
}
