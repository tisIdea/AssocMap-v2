<?php

namespace App\Services;

use App\Models\User;
use App\Support\UuidRecord;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class AssociationMeetings
{
    public function __construct(
        private AssociationWorkflowAccess $access,
        private MembershipApplications $applications,
        private ApplicantNotifications $notifications,
    ) {}

    public function schedule(User $actor, string $association, array $data): string
    {
        return DB::transaction(function () use ($actor, $association, $data): string {
            $president = $this->access->lockActor($actor, null);
            $record = $this->access->lockAssociation($association, exclusive: true);
            $this->access->requirePresident($president, $record->id);

            $id = UuidRecord::insert(DB::table('association_meetings'), [
                'association_id' => $association,
                'title' => $data['title'],
                'starts_at' => self::databaseInstant(CarbonImmutable::parse($data['starts_at'], 'Asia/Manila')),
                'location' => $data['location'] ?? null,
                'qualifies_for_membership' => $data['qualifies_for_membership'],
                'recorded_by' => $president->id,
                'created_at' => self::databaseInstant(now()), 'updated_at' => self::databaseInstant(now()),
            ]);
            app(AuditRecorder::class)->record('meeting.scheduled', 'success', 'meeting', $id, after: ['qualifies_for_membership' => (bool) $data['qualifies_for_membership']], actor: $president);

            $this->notifications->meeting($id);

            return $id;
        }, 3);
    }

    public function setAttendance(User $actor, AssociationMeetingReference $reference, array $data): void
    {
        DB::transaction(function () use ($actor, $reference, $data): void {
            $association = $reference->associationId;
            [$secretary, $reason] = $this->lockSecretary($actor, $association, $data['substitution_reason'] ?? null);
            $meeting = $this->lockMeeting($reference);
            $this->requireHeld($meeting);
            $this->requireSnapshot($meeting, $data['attendance_snapshot'] ?? null);
            if (array_key_exists('membership_ids', $data)) {
                throw ValidationException::withMessages(['membership_ids' => 'Record applicant attendance only.']);
            }

            $applicants = $data['application_ids'] ?? [];
            $applicantCount = self::eligibleApplicants($meeting)
                ->whereIn('id', $applicants)->count();

            if ($applicantCount !== count($applicants)) {
                throw ValidationException::withMessages(['application_ids' => 'Select eligible applicants in this association who applied before the meeting started.']);
            }

            $removed = DB::table('meeting_attendance')->where('association_id', $association)->where('meeting_id', $meeting->id)
                ->whereIn('application_id', self::eligibleApplicants($meeting)->select('id'))->whereNotIn('application_id', $applicants)->delete();
            $existing = DB::table('meeting_attendance')->where('association_id', $association)->where('meeting_id', $meeting->id)
                ->whereIn('application_id', $applicants)->pluck('application_id')->all();
            $applicants = array_values(array_diff($applicants, $existing));
            $defaults = ['association_id' => $association, 'meeting_id' => $meeting->id, 'recorded_by' => $secretary->id, 'substitution_reason' => $reason];
            if ($removed || $applicants) {
                app(AuditRecorder::class)->record('meeting.attendance_recorded', 'success', 'meeting', $meeting->id, after: ['added' => count($applicants), 'removed' => $removed, 'substituted' => $reason !== null], actor: $secretary);
            }
            foreach (array_chunk($applicants, 200) as $batch) {
                DB::table('meeting_attendance')->insert(array_map(
                    fn ($id) => $defaults + ['id' => (string) Str::uuid7(), 'application_id' => $id],
                    $batch,
                ));
            }
        }, 3);
    }

    public static function eligibleApplicants(?stdClass $meeting = null): Builder
    {
        // In meeting lists, compare each application with the outer meeting row.
        $association = $meeting ? $meeting->association_id : DB::raw('association_meetings.association_id');
        $start = $meeting ? $meeting->starts_at : DB::raw('association_meetings.starts_at');

        return DB::table('membership_applications')->where('association_id', $association)
            ->whereIn('status', ['submitted', 'verified', 'returned'])
            ->where(DB::raw('coalesce(submitted_at, consented_at)'), '<', $start);
    }

    public static function statusLabel(string $status, string $startsAt): string
    {
        return $status === 'scheduled' && ! CarbonImmutable::parse($startsAt, 'UTC')->isFuture()
            ? 'Pending Finalization' : ucfirst($status);
    }

    public function attendanceSummary(stdClass $meeting): array
    {
        $applicants = self::eligibleApplicants($meeting)
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix', 'status']);
        $attendance = DB::table('meeting_attendance')->where('association_id', $meeting->association_id)
            ->where('meeting_id', $meeting->id)->whereNotNull('application_id')
            ->orderBy('application_id')->pluck('application_id')->intersect($applicants->pluck('id'))->values();
        $snapshot = hash('sha256', $meeting->id.'|'.$applicants->pluck('id')->implode(',').'|'.$attendance->implode(','));

        return compact('applicants', 'attendance', 'snapshot');
    }

    private function requireSnapshot(stdClass $meeting, ?string $snapshot): void
    {
        if ($snapshot === null || $snapshot !== $this->attendanceSummary($meeting)['snapshot']) {
            throw ValidationException::withMessages(['attendance_snapshot' => 'Attendance changed. Reload the meeting and review the latest totals.']);
        }
    }

    public function decide(User $actor, AssociationMeetingReference $reference, string $status, ?string $snapshot = null, ?string $substitutionReason = null): void
    {
        DB::transaction(function () use ($actor, $reference, $status, $snapshot, $substitutionReason): void {
            $association = $reference->associationId;
            [$secretary, $reason] = $this->lockSecretary($actor, $association, $substitutionReason);
            $meeting = $this->lockMeeting($reference);
            if ($status === 'finalized') {
                $this->requireSnapshot($meeting, $snapshot);
            }
            if ($meeting->status === $status) {
                return;
            }

            if ($status === 'finalized') {
                $this->requireHeld($meeting);
            } elseif ($meeting->status !== 'scheduled') {
                throw ValidationException::withMessages(['meeting' => 'Only scheduled meetings can be cancelled.']);
            }

            $this->rows($association)->where('id', $meeting->id)->update([
                'status' => $status, 'updated_at' => self::databaseInstant(now()),
                'decided_by' => $secretary->id,
                'substitution_reason' => $reason,
                'finalized_by' => $status === 'finalized' ? $secretary->id : null,
                'finalized_at' => $status === 'finalized' ? self::databaseInstant(now()) : null,
            ]);

            app(AuditRecorder::class)->record('meeting.decided', 'success', 'meeting', $meeting->id, ['status' => $meeting->status], ['status' => $status, 'substituted' => $reason !== null], $secretary);
            if ($status === 'cancelled') {
                $this->notifications->meeting($meeting->id);
            }
            $this->applications->recheckVerified($association, $secretary);
        }, 3);
    }

    private function lockSecretary(User $actor, string $association, ?string $reason): array
    {
        $secretary = $this->access->lockActor($actor, null);
        $record = $this->access->lockAssociation($association, exclusive: true);
        $covering = $this->access->requireSecretaryDuty($secretary, $record->id);
        if ($covering && trim($reason ?? '') === '') {
            throw ValidationException::withMessages(['substitution_reason' => 'Enter a reason for recording as acting Secretary.']);
        }

        return [$secretary, $covering ? trim($reason) : null];
    }

    public static function databaseInstant(DateTimeInterface $date): string
    {
        $utc = CarbonImmutable::instance($date)->utc();

        return DB::getDriverName() === 'pgsql' ? $utc->toIso8601String() : $utc->toDateTimeString();
    }

    private function lockMeeting(AssociationMeetingReference $reference): stdClass
    {
        return $this->rows($reference->associationId)->where('id', $reference->meetingId)->lockForUpdate()->firstOrFail();
    }

    private function rows(string $association): Builder
    {
        return DB::table('association_meetings')->where('association_id', $association);
    }

    private function requireHeld(stdClass $meeting): void
    {
        if ($meeting->status !== 'scheduled' || CarbonImmutable::parse($meeting->starts_at)->isFuture()) {
            throw ValidationException::withMessages(['meeting' => 'Attendance can be recorded and finalized only for a scheduled meeting that has started.']);
        }
    }
}
