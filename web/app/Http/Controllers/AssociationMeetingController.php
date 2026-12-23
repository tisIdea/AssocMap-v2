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
use Illuminate\View\View;

class AssociationMeetingController extends Controller
{
    public function index(Request $request, string $association, AssociationWorkflowAccess $access, AssociationAccountAccess $accounts, AssociationMeetings $workflow): View
    {
        $data = DB::transaction(function () use ($request, $association, $access, $accounts, $workflow): array {
            $actor = $access->lockActor($request->user('web'), null);
            $association = $access->lockAssociation($association);
            $access->requireOfficer($actor, $association->id, 'secretary', 'president');
            $canSchedule = $accounts->canActAs($actor, $association->id, 'president');
            $canRecordAttendance = $accounts->canActAs($actor, $association->id, 'secretary');
            $meetings = DB::table('association_meetings')->where('association_id', $association->id)
                ->orderByDesc('starts_at')->orderByDesc('id')->paginate(15);

            $selected = null;
            $applicants = $attendance = collect();
            if ($canRecordAttendance && $request->filled('meeting')) {
                $id = $request->validate(['meeting' => ['uuid']])['meeting'];
                $selected = DB::table('association_meetings')->where('association_id', $association->id)->where('id', $id)->firstOrFail();
                $applicants = $workflow->eligibleApplicants($selected)
                    ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
                    ->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix']);
                $attendance = DB::table('meeting_attendance')->where('association_id', $association->id)
                    ->where('meeting_id', $selected->id)->whereNotNull('application_id')->pluck('application_id');
            }

            return compact('association', 'meetings', 'selected', 'applicants', 'attendance', 'canSchedule', 'canRecordAttendance');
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

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Meeting attendance saved.');
    }

    public function decide(AssociationMeetingRequest $request, string $association, string $meeting, AssociationMeetings $meetings): Response|RedirectResponse
    {
        $meetings->decide($request->user('web'), new AssociationMeetingReference($association, $meeting), $request->validated('status'));

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Meeting status updated.');
    }
}
