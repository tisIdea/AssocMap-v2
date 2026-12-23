<?php

namespace App\Services;

use App\Models\Association;
use App\Models\Membership;
use App\Models\MembershipApplication;
use App\Models\User;
use App\Support\ProjectSchema;
use App\Support\RosterIdentity;
use App\Support\UuidRecord;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class MembershipApplications
{
    private const REGISTRY = ['fishr_number', 'rsbsa_number'];

    private const ATTENDANCE_QUEUE_FIELDS = [
        'id', 'association_id', 'first_name', 'middle_name', 'last_name', 'suffix', 'status', 'submitted_at',
    ];

    private const DECISION_QUEUE_FIELDS = ['tracking_number', 'decline_reason'];

    private const VERIFICATION_QUEUE_FIELDS = ['contact_email', 'contact_number'];

    public function __construct(private AssociationWorkflowAccess $access) {}

    public function setOpen(User $actor, string $associationId, bool $open): void
    {
        DB::transaction(function () use ($actor, $associationId, $open): void {
            $president = $this->access->lockActor($actor, null);
            $association = $this->access->lockAssociation($associationId, exclusive: true);
            $this->access->requirePresident($president, $association->id);
            $association->forceFill(['membership_applications_open' => $open])->save();
        }, 3);
    }

    public function submit(string $associationId, array $details): array
    {
        return DB::transaction(function () use ($associationId, $details): array {
            $association = $this->access->lockAssociation($associationId, exclusive: true);
            if (! $association->membership_applications_open) {
                throw ValidationException::withMessages(['application' => 'This association is closed to new applications.']);
            }

            $details['contact_email'] = Str::lower($details['contact_email']);
            $duplicate = DB::table('membership_applications')->where('association_id', $association->id)
                ->where('contact_email', $details['contact_email'])->exists();
            if ($duplicate || $this->existingMember($association->id, $details)) {
                throw ValidationException::withMessages(['application' => 'Contact the association about an existing application or roster entry.']);
            }

            $id = UuidRecord::insert(DB::table('membership_applications'), Arr::except($details, 'consent') + [
                'association_id' => $association->id,
                'consented_at' => AssociationMeetings::databaseInstant(now()),
            ]);

            return ['id' => $id, 'status' => 'submitted'];
        }, 3);
    }

    public function verify(User $actor, string $id, array $details): array
    {
        return DB::transaction(function () use ($actor, $id, $details): array {
            $officer = $this->access->lockActor($actor, 'field_officer');
            $application = $this->lockApplication($id, $officer);
            if ($application->status !== 'submitted') {
                throw ValidationException::withMessages(['application' => 'The application is not at the required review step.']);
            }

            $registration = Arr::only($details, self::REGISTRY) + Arr::only($application->getAttributes(), self::REGISTRY);
            $this->requireNewMember($application, $registration);
            DB::table('membership_applications')->where('id', $id)->update($registration + [
                'status' => 'verified', 'verified_by' => $officer->id, 'verified_at' => now(),
            ]);

            $application = MembershipApplication::query()->findOrFail($id);
            $accepted = $this->acceptIfEligible($application, $officer);

            return ['id' => $application->id, 'status' => $accepted ? 'approved' : 'verified'];
        }, 3);
    }

    public function decide(User $actor, string $id, array $decision): array
    {
        return DB::transaction(function () use ($actor, $id, $decision): array {
            $reviewer = $this->access->lockActor($actor, null);
            $application = $this->lockApplication($id, $reviewer);
            $status = $decision['decision'];
            if ($application->status === $status) {
                return ['id' => $application->id, 'status' => $status];
            }

            if (! in_array($application->status, ['submitted', 'verified'], true)) {
                throw ValidationException::withMessages(['application' => 'This application already has a decision.']);
            }
            if ($status === 'approved') {
                if (! ProjectSchema::membershipAttendanceAvailable()) {
                    throw ValidationException::withMessages(['application' => 'Approval is unavailable until qualifying meeting attendance can be checked.']);
                }
                if (! $this->eligible($application)) {
                    throw ValidationException::withMessages(['application' => 'Approval requires officer verification and attendance at three consecutive qualifying meetings.']);
                }
                $this->accept($application, $reviewer, MembershipAcceptance::Manual);
            } else {
                if ($application->status === 'submitted' && ! ProjectSchema::membershipAttendanceAvailable()) {
                    throw ValidationException::withMessages(['application' => 'Verify this application before declining it.']);
                }
                DB::table('membership_applications')->where('id', $id)->update([
                    'status' => 'declined', 'decided_by' => $reviewer->id, 'decided_at' => AssociationMeetings::databaseInstant(now()),
                    'decline_reason' => $decision['decline_reason'],
                ]);
            }

            return ['id' => $application->id, 'status' => $status];
        }, 3);
    }

    public function reviewQueue(User $actor, string $associationId): LengthAwarePaginator
    {
        return DB::transaction(function () use ($actor, $associationId) {
            $viewer = $this->access->lockActor($actor, 'field_officer', null);
            $association = $this->access->lockAssociation($associationId);
            $this->requireReviewer($viewer, $association);

            $fields = [...self::ATTENDANCE_QUEUE_FIELDS, ...self::DECISION_QUEUE_FIELDS];
            if (ProjectSchema::membershipAttendanceAvailable()) {
                $fields[] = 'acceptance_method';
            }
            if ($viewer->staff_role === 'field_officer') {
                $fields = [...$fields, ...self::VERIFICATION_QUEUE_FIELDS];
            }

            return $this->queue(MembershipApplication::query()->where('association_id', $association->id), $fields);
        }, 3);
    }

    public function attendanceQueue(User $actor, string $associationId): LengthAwarePaginator
    {
        return DB::transaction(function () use ($actor, $associationId) {
            $secretary = $this->access->lockActor($actor, null);
            $association = $this->access->lockAssociation($associationId);
            $this->access->requireOfficer($secretary, $association->id, 'secretary');

            $pending = MembershipApplication::query()->where('association_id', $association->id)
                ->whereIn('status', ['submitted', 'verified']);

            return $this->queue($pending, self::ATTENDANCE_QUEUE_FIELDS);
        }, 3);
    }

    public function fieldOfficerReview(User $actor, string $id): MembershipApplication
    {
        return DB::transaction(function () use ($actor, $id): MembershipApplication {
            $officer = $this->access->lockActor($actor, 'field_officer');
            $application = $this->lockApplication($id, $officer);
            $application->attendance_streak = $this->attendanceStreak($application);

            return $application;
        }, 3);
    }

    private function lockApplication(string $id, User $actor): MembershipApplication
    {
        $associationId = DB::table('membership_applications')->where('id', $id)->firstOrFail(['association_id'])->association_id;
        $association = $this->access->lockAssociation($associationId, exclusive: true);
        $this->requireReviewer($actor, $association);

        return MembershipApplication::query()->where('association_id', $associationId)
            ->lockForUpdate()->findOrFail($id);
    }

    private function requireReviewer(User $actor, Association $association): void
    {
        if ($actor->staff_role === 'field_officer') {
            $this->access->requireStaffScope($actor, $association->id);

            return;
        }

        $this->access->requireOfficer($actor, $association->id, 'president', 'vice_president');
    }

    public function recheckVerified(string $associationId, User $actor): void
    {
        // Call while holding the association lock, also taken by submission, verification and decision.
        MembershipApplication::query()->where('association_id', $associationId)->where('status', 'verified')
            ->orderBy('id')->lockForUpdate()->chunkById(100, function ($applications) use ($actor): void {
                foreach ($applications as $application) {
                    $this->acceptIfEligible($application, $actor);
                }
            });
    }

    private function acceptIfEligible(MembershipApplication $application, User $trigger): bool
    {
        if (! $this->eligible($application) || $this->existingMember($application->association_id, $application->getAttributes())) {
            return false;
        }

        $this->accept($application, $trigger, MembershipAcceptance::Automatic);

        return true;
    }

    private function eligible(MembershipApplication $application): bool
    {
        return $application->status === 'verified' && $this->attendanceStreak($application) >= 3;
    }

    private function queue(Builder $applications, array $fields): LengthAwarePaginator
    {
        return $applications->orderByDesc('id')->paginate(25, [...$fields, 'consented_at', 'decided_at'])
            ->through(function (MembershipApplication $application): MembershipApplication {
                $application->attendance_streak = $this->attendanceStreak($application);
                unset($application->consented_at, $application->decided_at);

                return $application;
            })->withQueryString();
    }

    private function attendanceStreak(MembershipApplication $application): int
    {
        if (! ProjectSchema::membershipAttendanceAvailable()) {
            return 0;
        }

        $cutoff = $application->decided_at ?? AssociationMeetings::databaseInstant(now());
        $meetings = DB::table('association_meetings as meeting')
            ->leftJoin('meeting_attendance as attendance', function ($join) use ($application): void {
                $join->on('attendance.meeting_id', '=', 'meeting.id')->where('attendance.application_id', $application->id);
            })
            ->where('meeting.association_id', $application->association_id)
            ->where('meeting.qualifies_for_membership', true)
            ->where('meeting.status', '<>', 'cancelled')
            ->where('meeting.starts_at', '>', $application->consented_at)
            ->where('meeting.starts_at', '<=', $cutoff)
            ->orderByDesc('meeting.starts_at')->orderByDesc('meeting.id')
            ->select(['meeting.status', 'meeting.finalized_at', 'attendance.id as attendance_id']);

        $streak = 0;
        foreach ($meetings->cursor() as $meeting) {
            if (! $this->countsTowardStreak($meeting, $cutoff)) {
                break;
            }
            $streak++;
        }

        return $streak;
    }

    private function countsTowardStreak(stdClass $meeting, string $cutoff): bool
    {
        $attended = $meeting->attendance_id !== null;
        $finalized = $meeting->status === 'finalized';
        if (! $attended || ! $finalized) {
            return false;
        }

        return Carbon::parse($meeting->finalized_at)->lte($cutoff);
    }

    private function accept(MembershipApplication $application, User $actor, MembershipAcceptance $method): void
    {
        $membership = $this->createMembership($application);
        DB::table('membership_applications')->where('id', $application->id)->update([
            'status' => 'approved', 'decided_by' => $actor->id, 'decided_at' => AssociationMeetings::databaseInstant(now()),
            'membership_id' => $membership, 'acceptance_method' => $method->value,
        ]);
    }

    private function createMembership(MembershipApplication $application): string
    {
        $this->requireNewMember($application);
        $fields = Arr::only($application->getAttributes(), [
            'association_id', 'first_name', 'middle_name', 'last_name', 'suffix', 'birth_date', 'contact_email',
            'contact_number', ...self::REGISTRY,
        ]);

        return UuidRecord::insert(DB::table('memberships'), $fields + RosterIdentity::columns($fields) + [
            'joined_on' => now('Asia/Manila')->toDateString(),
        ]);
    }

    private function requireNewMember(MembershipApplication $application, array $registration = []): void
    {
        if ($this->existingMember($application->association_id, $registration + $application->getAttributes())) {
            throw ValidationException::withMessages(['application' => 'This application matches an existing roster entry.']);
        }
    }

    private function existingMember(string $associationId, array $details): bool
    {
        return Membership::query()->where('association_id', $associationId)
            ->where(function (Builder $query) use ($details): void {
                $query->whereRaw('LOWER(contact_email) = ?', [$details['contact_email']])
                    ->orWhereHas('user', fn (Builder $user) => $user->whereRaw('LOWER(email) = ?', [$details['contact_email']]));
                if (! empty($details['birth_date'])) {
                    $query->orWhere(fn (Builder $identity) => $identity->whereNull('ended_on')
                        ->where('identity_key', RosterIdentity::key($details))
                        ->where('birth_date', $details['birth_date']));
                }
                foreach (self::REGISTRY as $column) {
                    if (($details[$column] ?? null) !== null) {
                        $query->orWhere($column, $details[$column]);
                    }
                }
            })->exists();
    }
}
