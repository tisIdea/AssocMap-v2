<?php

namespace App\Services;

use App\Models\Membership;
use App\Models\OfficerTerm;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class AssociationMeetings
{
    public function __construct(
        private AssociationWorkflowAccess $access,
        private AssociationAccountAccess $accounts,
    ) {}

    public function schedule(User $actor, string $association, array $data): int|string
    {
        return DB::transaction(function () use ($actor, $association, $data): int|string {
            $president = $this->access->lockActor($actor, null);
            $record = $this->access->lockAssociation($association, exclusive: true);
            $this->access->requirePresident($president, $record->id);

            $startsAt = CarbonImmutable::parse($data['starts_at'], 'Asia/Manila');
            $deadline = $data['qualifies_for_membership'] ? self::databaseInstant($this->attendanceDeadline($startsAt)) : null;

            $values = [
                'association_id' => $association,
                'title' => $data['title'],
                'starts_at' => self::databaseInstant($startsAt),
                'location' => $data['location'] ?? null,
                'qualifies_for_membership' => $data['qualifies_for_membership'],
                'recorded_by' => $president->id,
                'created_at' => now(), 'updated_at' => now(),
            ];
            if (Schema::hasColumn('association_meetings', 'attendance_edits_close_at')) {
                $values['attendance_edits_close_at'] = $deadline;
            }
            if (Schema::getColumnType('association_meetings', 'id') === 'uuid') {
                $id = (string) Str::uuid7();
                DB::table('association_meetings')->insert($values + ['id' => $id]);
            } else {
                $id = DB::table('association_meetings')->insertGetId($values);
            }
            // The event omits meeting titles and locations, which can contain personal information.
            app(AuditRecorder::class)->record('operation.meeting_scheduled', 'success', 'association_meeting', (string) $id, after: ['qualifies_for_membership' => (bool) $data['qualifies_for_membership']], authenticatedActor: $president);

            return $id;
        }, 3);
    }

    public function setAttendance(User $actor, AssociationMeetingReference $reference, array $data): void
    {
        DB::transaction(function () use ($actor, $reference): void {
            $this->lockAttendanceOfficer($actor, $reference->associationId);
            $this->lockMeeting($reference);
            throw ValidationException::withMessages(['attendance' => 'Applicant attendance requires confirmed QR scanning.']);
        }, 3);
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
            $qr = DB::table('qr_attendance_sessions')->where('meeting_id', $meeting->id)->first();
            if ($status === 'finalized' && $meeting->qualifies_for_membership) {
                $this->access->requireOfficer($recorder, $association, 'secretary');
                abort_unless($qr?->closed_at || (! $qr && (($meeting->attendance_submitted_at ?? null) || DB::table('meeting_attendance')->where('meeting_id', $meeting->id)->exists())), 422, 'Close QR attendance before finalizing.');
            } elseif ($status === 'finalized') {
                $substitution = $this->substitutionReason($recorder, $association, $reason
                    ?? ((string) ($meeting->attendance_submitted_by ?? '') === (string) $recorder->id ? ($meeting->attendance_substitution_reason ?? null) : null));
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

            $values = [
                'status' => $status, 'updated_at' => now(),
                'finalized_by' => $status === 'finalized' ? $recorder->id : null,
                'finalized_at' => $status === 'finalized' ? self::databaseInstant(now()) : null,
            ];
            if (Schema::hasColumn('association_meetings', 'finalization_substitution_reason')) {
                $values['finalization_substitution_reason'] = $substitution;
            }
            $this->rows($association)->where('id', $meeting->id)->update($values);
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
        if ($this->accounts->canActAs($officer, $association, 'secretary')) {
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
        $deadline = ($meeting->attendance_edits_close_at ?? null) === null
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
