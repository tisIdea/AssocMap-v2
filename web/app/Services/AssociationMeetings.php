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
    public function __construct(private AssociationWorkflowAccess $access, private MembershipApplications $applications) {}

    public function schedule(User $actor, string $association, array $data): string
    {
        return DB::transaction(function () use ($actor, $association, $data): string {
            $president = $this->access->lockActor($actor, null);
            $record = $this->access->lockAssociation($association, exclusive: true);
            $this->access->requirePresident($president, $record->id);

            return UuidRecord::insert(DB::table('association_meetings'), [
                'association_id' => $association,
                'title' => $data['title'],
                'starts_at' => self::databaseInstant(CarbonImmutable::parse($data['starts_at'], 'Asia/Manila')),
                'location' => $data['location'] ?? null,
                'qualifies_for_membership' => $data['qualifies_for_membership'],
                'recorded_by' => $president->id,
                'created_at' => self::databaseInstant(now()), 'updated_at' => self::databaseInstant(now()),
            ]);
        }, 3);
    }

    public function setAttendance(User $actor, AssociationMeetingReference $reference, array $data): void
    {
        DB::transaction(function () use ($actor, $reference, $data): void {
            $association = $reference->associationId;
            $secretary = $this->lockSecretary($actor, $association);
            $meeting = $this->lockMeeting($reference);
            $this->requireHeld($meeting);
            if (array_key_exists('membership_ids', $data)) {
                throw ValidationException::withMessages(['membership_ids' => 'Record applicant attendance only.']);
            }

            $applicants = $data['application_ids'] ?? [];
            $applicantCount = $this->eligibleApplicants($meeting)
                ->whereIn('id', $applicants)->count();

            if ($applicantCount !== count($applicants)) {
                throw ValidationException::withMessages(['application_ids' => 'Select eligible applicants in this association who applied before the meeting started.']);
            }

            DB::table('meeting_attendance')->where('association_id', $association)->where('meeting_id', $meeting->id)
                ->whereIn('application_id', $this->eligibleApplicants($meeting)->select('id'))->delete();
            $defaults = ['association_id' => $association, 'meeting_id' => $meeting->id, 'recorded_by' => $secretary->id];
            foreach (array_chunk($applicants, 200) as $batch) {
                DB::table('meeting_attendance')->insert(array_map(
                    fn ($id) => $defaults + ['id' => (string) Str::uuid7(), 'application_id' => $id],
                    $batch,
                ));
            }
        }, 3);
    }

    public function eligibleApplicants(stdClass $meeting): Builder
    {
        return DB::table('membership_applications')->where('association_id', $meeting->association_id)
            ->whereIn('status', ['submitted', 'verified'])->whereRaw('coalesce(submitted_at, consented_at) < ?', [$meeting->starts_at]);
    }

    public static function statusLabel(string $status, string $startsAt): string
    {
        return $status === 'scheduled' && ! CarbonImmutable::parse($startsAt, 'UTC')->isFuture()
            ? 'Pending Finalization' : ucfirst($status);
    }

    public function attendanceSummary(stdClass $meeting): array
    {
        $applicants = $this->eligibleApplicants($meeting)
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix', 'status']);
        $attendance = DB::table('meeting_attendance')->where('association_id', $meeting->association_id)
            ->where('meeting_id', $meeting->id)->whereNotNull('application_id')
            ->orderBy('application_id')->pluck('application_id')->intersect($applicants->pluck('id'))->values();
        $snapshot = hash('sha256', $applicants->pluck('id')->implode(',').'|'.$attendance->implode(','));

        return compact('applicants', 'attendance', 'snapshot');
    }

    public function decide(User $actor, AssociationMeetingReference $reference, string $status, ?string $snapshot = null): void
    {
        DB::transaction(function () use ($actor, $reference, $status, $snapshot): void {
            $association = $reference->associationId;
            $secretary = $this->lockSecretary($actor, $association);
            $meeting = $this->lockMeeting($reference);
            if ($meeting->status === $status) {
                return;
            }

            if ($status === 'finalized') {
                $this->requireHeld($meeting);
                if ($snapshot !== null && $snapshot !== $this->attendanceSummary($meeting)['snapshot']) {
                    throw ValidationException::withMessages(['meeting' => 'Attendance changed. Review the latest totals before finalizing.']);
                }
            } elseif ($meeting->status !== 'scheduled') {
                throw ValidationException::withMessages(['meeting' => 'Only scheduled meetings can be cancelled.']);
            }

            $this->rows($association)->where('id', $meeting->id)->update([
                'status' => $status, 'updated_at' => self::databaseInstant(now()),
                'finalized_by' => $status === 'finalized' ? $secretary->id : null,
                'finalized_at' => $status === 'finalized' ? self::databaseInstant(now()) : null,
            ]);

            $this->applications->recheckVerified($association, $secretary);
        }, 3);
    }

    private function lockSecretary(User $actor, string $association): User
    {
        $secretary = $this->access->lockActor($actor, null);
        $record = $this->access->lockAssociation($association, exclusive: true);
        $this->access->requireOfficer($secretary, $record->id, 'secretary');

        return $secretary;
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
