<?php

namespace App\Services;

use App\Models\Membership;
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
                'created_at' => now(), 'updated_at' => now(),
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
            $members = $data['membership_ids'] ?? [];
            $applicants = $data['application_ids'] ?? [];
            $memberCount = Membership::query()->where('association_id', $association)
                ->currentOn(CarbonImmutable::parse($meeting->starts_at)->tz('Asia/Manila')->toDateString())
                ->whereIn('id', $members)->count();
            $applicantCount = DB::table('membership_applications')->where('association_id', $association)
                ->whereIn('status', ['submitted', 'verified'])->where('consented_at', '<', $meeting->starts_at)
                ->whereIn('id', $applicants)->count();

            if ($memberCount !== count($members) || $applicantCount !== count($applicants)) {
                throw ValidationException::withMessages(['attendance' => 'Select eligible attendees in this association at the time of the meeting.']);
            }

            DB::table('meeting_attendance')->where('meeting_id', $meeting->id)->delete();
            $defaults = ['association_id' => $association, 'meeting_id' => $meeting->id, 'recorded_by' => $secretary->id];
            $rows = [
                ...array_map(fn ($id) => $defaults + ['membership_id' => $id, 'application_id' => null], $members),
                ...array_map(fn ($id) => $defaults + ['membership_id' => null, 'application_id' => $id], $applicants),
            ];
            foreach (array_chunk($rows, 200) as $batch) {
                DB::table('meeting_attendance')->insert(array_map(fn (array $row) => ['id' => (string) Str::uuid7()] + $row, $batch));
            }
        }, 3);
    }

    public function decide(User $actor, AssociationMeetingReference $reference, string $status): void
    {
        DB::transaction(function () use ($actor, $reference, $status): void {
            $association = $reference->associationId;
            $secretary = $this->lockSecretary($actor, $association);
            $meeting = $this->lockMeeting($reference);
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
