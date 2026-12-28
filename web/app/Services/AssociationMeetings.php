<?php

namespace App\Services;

use App\Models\Membership;
use App\Models\OfficerTerm;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class AssociationMeetings
{
    public function __construct(
        private AssociationWorkflowAccess $access,
        private AssociationAccountAccess $accounts,
    ) {}

    public function schedule(User $actor, string $association, array $data): int
    {
        return DB::transaction(function () use ($actor, $association, $data): int {
            $president = $this->access->lockActor($actor, null);
            $record = $this->access->lockAssociation($association, exclusive: true);
            $this->access->requirePresident($president, $record->id);

            $startsAt = CarbonImmutable::parse($data['starts_at'], 'Asia/Manila');
            $deadline = $data['qualifies_for_membership'] ? self::databaseInstant($this->attendanceDeadline($startsAt)) : null;

            $id = DB::table('association_meetings')->insertGetId([
                'association_id' => $association,
                'title' => $data['title'],
                'starts_at' => self::databaseInstant($startsAt),
                'location' => $data['location'] ?? null,
                'qualifies_for_membership' => $data['qualifies_for_membership'],
                'attendance_edits_close_at' => $deadline,
                'recorded_by' => $president->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            // The event omits meeting titles and locations, which can contain personal information.
            app(AuditRecorder::class)->record('operation.meeting_scheduled', 'success', 'association_meeting', (string) $id, after: ['qualifies_for_membership' => (bool) $data['qualifies_for_membership']], authenticatedActor: $president);

            return $id;
        }, 3);
    }

    public function setAttendance(User $actor, AssociationMeetingReference $reference, array $data): void
    {
        DB::transaction(function () use ($actor, $reference, $data): void {
            $association = $reference->associationId;
            $recorder = $this->lockAttendanceOfficer($actor, $association);
            // Lock the meeting before checking or writing its one-time attendance submission.
            $meeting = $this->lockMeeting($reference);
            $substitution = $this->substitutionReason($recorder, $association, $data['substitution_reason'] ?? null);
            $this->requireUnrecordedAttendance($meeting);
            $submittedAt = CarbonImmutable::now();
            $late = $this->attendanceIsLate($meeting, $submittedAt);
            $reason = trim($data['late_reason'] ?? '');
            if ($late && $reason === '') {
                throw ValidationException::withMessages(['late_reason' => 'Explain why attendance is being submitted late.']);
            }
            $members = $data['members'] ?? [];
            $applicants = $data['applicants'] ?? [];
            [$eligibleMembers, $eligibleApplicants] = $this->attendeeQueries($meeting);

            $this->requireCompleteList($eligibleMembers->pluck('id')->all(), $members);
            $this->requireCompleteList($eligibleApplicants->pluck('id')->all(), $applicants);
            if ($substitution !== null) {
                $this->requireSecretaryAbsent($meeting, $members);
            }
            $defaults = ['association_id' => $association, 'meeting_id' => $meeting->id, 'recorded_by' => $recorder->id];
            $rows = [];
            foreach ($members as $id => $outcome) {
                $rows[] = $defaults + ['membership_id' => $id, 'application_id' => null, 'present' => $outcome === 'present'];
            }
            foreach ($applicants as $id => $outcome) {
                $rows[] = $defaults + ['membership_id' => null, 'application_id' => $id, 'present' => $outcome === 'present'];
            }
            foreach (array_chunk($rows, 200) as $batch) {
                DB::table('meeting_attendance')->insert($batch);
            }
            $this->rows($association)->where('id', $meeting->id)->update([
                'attendance_submitted_at' => self::databaseInstant($submittedAt),
                'attendance_submitted_by' => $recorder->id,
                'attendance_substitution_reason' => $substitution,
                'late_attendance_reason' => $late ? $reason : null,
                'updated_at' => $submittedAt,
            ]);
            app(AuditRecorder::class)->record('operation.meeting_attendance_recorded', 'success', 'association_meeting', (string) $meeting->id, after: ['late' => $late, 'substituted' => $substitution !== null], authenticatedActor: $recorder);
        }, 3);
    }

    private function requireCompleteList(array $eligibleIds, array $outcomes): void
    {
        $keys = array_keys($outcomes);
        if (array_diff($eligibleIds, $keys) || array_diff($keys, $eligibleIds)
            || array_diff($outcomes, ['present', 'absent'])) {
            throw ValidationException::withMessages(['attendance' => 'Mark every eligible attendee Present or Absent. Reload the meeting if the list has changed.']);
        }
    }

    public function decide(User $actor, AssociationMeetingReference $reference, string $status, ?string $reason = null): void
    {
        DB::transaction(function () use ($actor, $reference, $status, $reason): void {
            $association = $reference->associationId;
            $recorder = $status === 'cancelled'
                ? $this->lockSecretary($actor, $association)
                : $this->lockAttendanceOfficer($actor, $association);
            $meeting = $this->lockMeeting($reference);
            $substitution = null;
            if ($status === 'finalized') {
                $substitution = $this->substitutionReason($recorder, $association, $reason
                    ?? ((int) $meeting->attendance_submitted_by === $recorder->id ? $meeting->attendance_substitution_reason : null));
                if ($substitution !== null) {
                    $members = DB::table('meeting_attendance')->where('meeting_id', $meeting->id)
                        ->whereNotNull('membership_id')->pluck('present', 'membership_id')
                        ->map(fn ($present) => $present ? 'present' : 'absent')->all();
                    // A recorded presence contradicts the substitution declaration.
                    $this->requireSecretaryAbsent($meeting, $members, requireRecorded: false);
                }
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
                'status' => $status, 'updated_at' => now(),
                'finalized_by' => $status === 'finalized' ? $recorder->id : null,
                'finalization_substitution_reason' => $substitution,
                'finalized_at' => $status === 'finalized' ? self::databaseInstant(now()) : null,
            ]);
            app(AuditRecorder::class)->record('operation.meeting_decided', 'success', 'association_meeting', (string) $meeting->id, ['status' => $meeting->status], ['status' => $status], $recorder);

        }, 3);
    }

    private function lockAttendanceOfficer(User $actor, string $association): User
    {
        $officer = $this->access->lockActor($actor, null);
        $record = $this->access->lockAssociation($association, exclusive: true);
        $this->access->requireOfficer($officer, $record->id, 'secretary', 'president', 'vice_president');

        return $officer;
    }

    private function substitutionReason(User $officer, string $association, ?string $reason): ?string
    {
        if ($this->accounts->canActAs($officer, (int) $association, 'secretary')) {
            return null;
        }
        $reason = trim($reason ?? '');
        abort_if($reason === '', 403, 'Provide a reason for substituting for the unavailable Secretary.');

        return $reason;
    }

    private function requireSecretaryAbsent(stdClass $meeting, array $members, bool $requireRecorded = true): void
    {
        foreach ($this->secretaryIdsAtMeeting($meeting) as $id) {
            $outcome = $members[$id] ?? null;
            if ($outcome === 'present' || ($requireRecorded && $outcome !== 'absent')) {
                throw ValidationException::withMessages(['substitution_reason' => 'The Secretary must be absent for a substitute officer to act.']);
            }
        }
    }

    public function secretaryIdsAtMeeting(stdClass $meeting): array
    {
        $day = CarbonImmutable::parse($meeting->starts_at, 'UTC')->tz('Asia/Manila')->toDateString();

        return OfficerTerm::query()->where('association_id', $meeting->association_id)
            ->where('position', 'secretary')->currentOn($day)
            ->whereHas('membership', fn ($query) => $query->currentOn($day))
            ->pluck('membership_id')->all();
    }

    private function lockSecretary(User $actor, string $association): User
    {
        $secretary = $this->access->lockActor($actor, null);
        $record = $this->access->lockAssociation($association, exclusive: true);
        $this->access->requireOfficer($secretary, $record->id, 'secretary');

        return $secretary;
    }

    public function attendeeQueries(stdClass $meeting): array
    {
        $meetingDay = CarbonImmutable::parse($meeting->starts_at)->tz('Asia/Manila')->toDateString();

        return [
            Membership::query()->where('association_id', $meeting->association_id)->currentOn($meetingDay)
                ->whereNotExists(function (Builder $query) use ($meeting): void {
                    // A same-day approval after the meeting belongs on the applicant list only.
                    $query->selectRaw('1')->from('membership_applications')
                        ->whereColumn('membership_applications.membership_id', 'memberships.id')
                        ->where('membership_applications.association_id', $meeting->association_id)
                        ->where('membership_applications.decided_at', '>', $meeting->starts_at);
                }),
            DB::table('membership_applications')->where('association_id', $meeting->association_id)
                ->where('consented_at', '<', $meeting->starts_at)
                ->where(fn (Builder $query) => $query->whereIn('status', ['submitted', 'verified'])
                    ->orWhere('decided_at', '>', $meeting->starts_at)),
        ];
    }

    public function attendanceIsLate(stdClass $meeting, ?DateTimeInterface $at = null): bool
    {
        if (! $meeting->qualifies_for_membership) {
            return false;
        }

        // Older qualifying meetings may not have a stored deadline.
        $deadline = $meeting->attendance_edits_close_at === null
            ? $this->attendanceDeadline(CarbonImmutable::parse($meeting->starts_at, 'UTC'))
            : CarbonImmutable::parse($meeting->attendance_edits_close_at, 'UTC');

        return $deadline->lte($at ?? now());
    }

    private function attendanceDeadline(CarbonImmutable $startsAt): CarbonImmutable
    {
        return $startsAt->tz('Asia/Manila')->startOfDay()->addDay();
    }

    public function meetingHasStarted(stdClass $meeting): bool
    {
        return CarbonImmutable::parse($meeting->starts_at, 'UTC')->lte(now());
    }

    private function requireUnrecordedAttendance(stdClass $meeting): void
    {
        // This module records attendance only for meetings involving membership applications.
        if (! $meeting->qualifies_for_membership) {
            throw ValidationException::withMessages(['attendance' => 'Attendance is recorded only for membership application meetings.']);
        }
        if (! in_array($meeting->status, ['scheduled', 'finalized'], true) || ! $this->meetingHasStarted($meeting)) {
            throw ValidationException::withMessages(['meeting' => 'Attendance is available only after an uncancelled meeting starts.']);
        }
        if ($meeting->attendance_submitted_at !== null
            || DB::table('meeting_attendance')->where('meeting_id', $meeting->id)->exists()) {
            throw ValidationException::withMessages(['attendance' => 'Attendance has already been recorded and is locked.']);
        }
        if ($meeting->status === 'finalized' && ! $this->attendanceIsLate($meeting)) {
            throw ValidationException::withMessages(['attendance' => 'This meeting is finalized. Late submission is available only after its attendance deadline.']);
        }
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
        if ($meeting->status !== 'scheduled' || ! $this->meetingHasStarted($meeting)) {
            throw ValidationException::withMessages(['meeting' => 'Attendance can be recorded and finalized only for a scheduled meeting that has started.']);
        }
    }
}
