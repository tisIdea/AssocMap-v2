<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AttendanceCorrections
{
    public function __construct(private AssociationWorkflowAccess $access, private MembershipApplications $applications) {}

    public function roster(object $meeting)
    {
        return DB::table('membership_applications as a')->where('a.association_id', $meeting->association_id)
            ->whereRaw('coalesce(a.submitted_at,a.consented_at) < ?', [$meeting->starts_at])
            ->where(fn ($q) => $q->whereNull('a.decided_at')->orWhere('a.decided_at', '>=', $meeting->finalized_at))
            ->leftJoin('meeting_attendance as original', fn ($j) => $j->on('original.application_id', '=', 'a.id')->where('original.meeting_id', $meeting->id))
            ->select('a.id', 'a.first_name', 'a.last_name', 'a.middle_name', 'a.suffix', 'a.membership_id')
            ->selectRaw("coalesce((select proposed_present from attendance_corrections where meeting_id=? and application_id=a.id and decision='approved' order by decided_at desc,id desc limit 1),original.id is not null) as present", [$meeting->id])
            ->selectRaw('(select id from attendance_corrections where meeting_id=? and application_id=a.id order by requested_at desc,id desc limit 1) as latest', [$meeting->id])
            ->orderBy('a.last_name')->orderBy('a.id');
    }

    public function request(User $actor, string $association, string $meeting, array $data): void
    {
        DB::transaction(function () use ($actor, $association, $meeting, $data) {
            $actor = $this->access->lockActor($actor, null);
            $this->access->lockAssociation($association, true);
            $cover = $this->access->requireSecretaryDuty($actor, $association);
            $held = $this->meeting($association, $meeting);
            $row = $this->roster($held)->where('a.id', $data['application_id'])->firstOrFail();
            abort_if($row->latest !== ($data['latest'] ?? null) || $row->present === (bool) $data['present'] ||
                DB::table('attendance_corrections')->where('id', $row->latest)->whereNull('decision')->exists(), 409);
            DB::table('attendance_corrections')->insert(['id' => (string) Str::uuid7(), 'association_id' => $association,
                'meeting_id' => $meeting, 'application_id' => $row->id, 'previous_present' => $row->present, 'proposed_present' => (bool) $data['present'],
                'requested_by' => $actor->id, 'reason' => $data['reason'], 'substitute' => $cover]);
        }, 3);
    }

    private function meeting(string $association, string $meeting): object
    {
        return DB::table('association_meetings')->where('association_id', $association)->where('status', 'finalized')->where('id', $meeting)->lockForUpdate()->firstOrFail();
    }

    public function inbox(User $actor, string $association)
    {
        $record = $this->access->fieldOfficerAssociation($actor, $association);
        $requests = DB::table('attendance_corrections as c')->where('c.association_id', $association)
            ->join('membership_applications as a', 'a.id', '=', 'c.application_id')->join('association_meetings as m', 'm.id', '=', 'c.meeting_id')
            ->select('c.*', 'm.title', 'm.starts_at', 'a.first_name', 'a.last_name')
            ->orderByRaw('(c.decision is null or (c.review_membership_id is not null and c.reviewed_at is null)) desc')
            ->orderByDesc('c.requested_at')->paginate(20);

        return ['association' => $record, 'requests' => $requests];
    }

    public function decide(User $actor, string $association, string $id, array $data): void
    {
        DB::transaction(function () use ($actor, $association, $id, $data) {
            $actor = $this->access->lockActor($actor, 'field_officer');
            $this->access->lockAssociation($association, true);
            $this->access->lockStaffAssignment($actor, $association);
            $query = DB::table('attendance_corrections')->where('association_id', $association)->where('id', $id);
            $request = (clone $query)->lockForUpdate()->firstOrFail();
            abort_if($request->requested_by === $actor->id, 403);
            if ($data['decision'] === 'reviewed') {
                abort_unless($request->review_membership_id && ! $request->reviewed_at, 409);
                $query->update(['reviewed_by' => $actor->id, 'reviewed_at' => DB::raw('clock_timestamp()'), 'review_note' => $data['reason']]);

                return;
            }
            abort_if($request->decision !== null, 409);
            $approved = $data['decision'] === 'approved';
            $meeting = $this->meeting($association, $request->meeting_id);
            $row = $this->roster($meeting)->where('a.id', $request->application_id)->firstOrFail();
            abort_if($row->latest !== $id || $row->present !== $request->previous_present, 409);
            $query->update(['decision' => $data['decision'], 'decided_by' => $actor->id, 'decided_at' => DB::raw('clock_timestamp()'),
                'decision_reason' => $data['reason'], 'review_membership_id' => $approved && $meeting->qualifies_for_membership ? $row->membership_id : null]);
            if ($approved && $meeting->qualifies_for_membership) {
                $this->applications->recheckVerified($association, $actor);
            }
        }, 3);
    }
}
