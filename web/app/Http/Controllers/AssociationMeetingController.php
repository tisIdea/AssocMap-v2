<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssociationMeetingRequest;
use App\Http\Requests\AttendanceCorrectionRequest;
use App\Models\AssociationPosition;
use App\Services\AssociationAccountAccess;
use App\Services\AssociationMeetingReference;
use App\Services\AssociationMeetings;
use App\Services\AssociationWorkflowAccess;
use App\Services\AttendanceCorrections;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AssociationMeetingController extends Controller
{
    public function index(Request $request, string $association, AssociationWorkflowAccess $access, AssociationAccountAccess $accounts, AssociationMeetings $workflow): View
    {
        $data = DB::transaction(function () use ($request, $association, $access, $accounts, $workflow): array {
            $actor = $access->lockActor($request->user('web'), null);
            $association = $access->lockAssociation($association);
            $access->requireMember($actor, $association->id);
            $canSchedule = $accounts->canActAs($actor, $association->id, 'president');
            $covering = $accounts->coversVacancy($actor, $association->id, AssociationPosition::Secretary);
            $canRecordAttendance = $covering || $accounts->canActAs($actor, $association->id, 'secretary');
            abort_unless($canSchedule || $canRecordAttendance, 403);
            $meetings = DB::table('association_meetings')->where('association_id', $association->id)
                ->when($canRecordAttendance, fn ($query) => $query->select('association_meetings.*')
                    ->selectSub(AssociationMeetings::eligibleApplicants()->selectRaw('1')->limit(1), 'has_applicants'))
                ->orderByDesc('starts_at')->orderByDesc('id')->paginate(15);

            $selected = null;
            $summary = [];
            if ($canRecordAttendance && $request->filled('meeting')) {
                $id = $request->validate(['meeting' => ['uuid']])['meeting'];
                $selected = DB::table('association_meetings')->where('association_id', $association->id)->where('id', $id)->firstOrFail();
                if ($selected->status === 'scheduled') {
                    $summary = $workflow->attendanceSummary($selected);
                } elseif ($selected->status === 'finalized') {
                    $summary = ['corrections' => app(AttendanceCorrections::class)->roster($selected)->paginate(25, ['*'], 'applicants')->withQueryString()];
                }
            }

            return compact('association', 'meetings', 'selected', 'canSchedule', 'canRecordAttendance', 'covering') + $summary;
        }, 3);

        return view('member.meetings', $data);
    }

    public function correction(AttendanceCorrectionRequest $request, string $association, string $meeting, AttendanceCorrections $corrections): RedirectResponse
    {
        $corrections->request($request->user('web'), $association, $meeting, $request->validated());

        return back(303)->with('status', 'Correction sent to the assigned Field Officer.');
    }

    public function inbox(Request $request, string $association, AttendanceCorrections $corrections): View
    {
        return view('field-officer.attendance-corrections', $corrections->inbox($request->user('web'), $association));
    }

    public function reviewCorrection(AttendanceCorrectionRequest $request, string $association, string $correction, AttendanceCorrections $corrections): RedirectResponse
    {
        $corrections->decide($request->user('web'), $association, $correction, $request->validated());

        return back(303)->with('status', 'Review recorded.');
    }

    public function schedule(AssociationMeetingRequest $request, string $association, AssociationMeetings $meetings): JsonResponse|RedirectResponse
    {
        $id = $meetings->schedule($request->user('web'), $association, $request->validated());

        return $request->expectsJson() ? response()->json(['id' => $id], 201) : back(303)->with('status', 'Meeting scheduled.');
    }

    public function attendance(AssociationMeetingRequest $request, string $association, string $meeting, AssociationMeetings $meetings): Response|RedirectResponse
    {
        $meetings->setAttendance($request->user('web'), new AssociationMeetingReference($association, $meeting), $request->validated());

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Meeting attendance saved.');
    }

    public function decide(AssociationMeetingRequest $request, string $association, string $meeting, AssociationMeetings $meetings): Response|RedirectResponse
    {
        $meetings->decide($request->user('web'), new AssociationMeetingReference($association, $meeting),
            $request->validated('status'), $request->validated('attendance_snapshot'), $request->validated('substitution_reason'));

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Meeting status updated.');
    }
}
