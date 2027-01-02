<?php

namespace App\Services;

use App\Models\Association;
use App\Models\Membership;
use App\Models\User;
use App\Support\MembershipDeclineReason;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class MembershipApplications
{
    private const REGISTRY = ['fishr_number', 'rsbsa_number'];

    public function __construct(private AssociationWorkflowAccess $access) {}

    public function setOpen(User $actor, string $associationId, bool $open): void
    {
        DB::transaction(function () use ($actor, $associationId, $open): void {
            $president = $this->access->lockActor($actor, null);
            $association = $this->access->lockAssociation($associationId, exclusive: true);
            $this->access->requirePresident($president, $association->id);
            $previous = (bool) $association->membership_applications_open;
            $association->forceFill(['membership_applications_open' => $open])->save();
            if ($previous !== $open) {
                app(AuditRecorder::class)->record('membership.intake_changed', 'success', 'association', (string) $association->id, ['open' => $previous], ['open' => $open], $president);
            }
        }, 3);
    }

    public function submit(string $associationId, array $details): array
    {
        return DB::transaction(function () use ($associationId, $details): array {
            $association = $this->access->lockAssociation($associationId, exclusive: true);
            if (! app(MembershipIntake::class)->isOpen($association)) {
                throw ValidationException::withMessages(['application' => 'This association is closed to new applications.']);
            }
            if (! app(ProjectSites::class)->publicAssociationIds()->where('projects.association_id', $association->id)->exists()) {
                throw ValidationException::withMessages(['application' => 'This association needs an eligible public project site before accepting applications.']);
            }

            $details['contact_email'] = Str::lower($details['contact_email']);
            $duplicate = DB::table('membership_applications')->where('association_id', $association->id)
                ->where('contact_email', $details['contact_email'])->exists();
            if ($duplicate || $this->existingMember($association->id, $details)) {
                throw ValidationException::withMessages(['application' => 'Contact the association about an existing application or roster entry.']);
            }

            $fields = Arr::except($details, 'consent') + [
                'association_id' => $association->id,
                'consented_at' => AssociationMeetings::databaseInstant(now()),
            ];
            if (Schema::getColumnType('membership_applications', 'id') === 'uuid') {
                $id = (string) Str::uuid7();
                DB::table('membership_applications')->insert($fields + ['id' => $id]);
            } else {
                $id = DB::table('membership_applications')->insertGetId($fields);
            }

            // The application ID is sufficient; applicant details and tracking secrets stay private.
            app(AuditRecorder::class)->record('membership.application_submitted', 'success', 'membership_application', (string) $id);

            return ['id' => $id, 'status' => 'submitted'];
        }, 3);
    }

    public function verify(User $actor, string $id, array $details): array
    {
        return DB::transaction(function () use ($actor, $id): array {
            $officer = $this->access->lockActor($actor, 'field_officer');
            $application = $this->lockApplication($id, $officer);
            if ($application->status !== 'submitted') {
                throw ValidationException::withMessages(['application' => 'The application is not at the required review step.']);
            }

            $this->requireNewMember($application);
            DB::table('membership_applications')->where('id', $id)->update([
                'status' => 'verified', 'verified_by' => $officer->id, 'verified_at' => now(),
            ]);

            // Verification records the Field Officer's check; only an association decision approves membership.
            $application = DB::table('membership_applications')->where('id', $id)->firstOrFail();
            app(AuditRecorder::class)->record('membership.application_verified', 'success', 'membership_application', (string) $id, ['status' => 'submitted'], ['status' => 'verified'], $officer);

            return ['id' => $application->id, 'status' => 'verified'];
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
                if (! $this->eligible($application)) {
                    throw ValidationException::withMessages(['application' => 'Approval requires Field Officer verification.']);
                }
                $this->accept($application, $reviewer, MembershipAcceptance::Manual);
            } else {
                $reason = MembershipDeclineReason::from($decision['decline_reason']);
                DB::table('membership_applications')->where('id', $id)->update([
                    'status' => 'declined', 'decided_by' => $reviewer->id, 'decided_at' => AssociationMeetings::databaseInstant(now()),
                    'decline_reason' => $reason->label(),
                    'applicant_decline_reason_code' => $reason->value,
                ]);
            }

            app(AuditRecorder::class)->record('membership.application_decided', 'success', 'membership_application', (string) $id, ['status' => $application->status], ['status' => $status], $reviewer);

            return ['id' => $application->id, 'status' => $status];
        }, 3);
    }

    public function reviewQueue(User $actor, string $associationId): array
    {
        return DB::transaction(function () use ($actor, $associationId): array {
            $viewer = $this->access->lockActor($actor, 'field_officer', null);
            $association = $this->access->lockAssociation($associationId);
            $this->requireReviewer($viewer, $association);

            return DB::table('membership_applications')->where('association_id', $association->id)
                ->orderByDesc('id')->paginate(25)->through(function (stdClass $application): stdClass {
                    $application->attendance_streak = $this->attendanceStreak($application);

                    return $application;
                })->toArray();
        }, 3);
    }

    public function fieldOfficerReview(User $actor, string $id): stdClass
    {
        return DB::transaction(function () use ($actor, $id): stdClass {
            $officer = $this->access->lockActor($actor, 'field_officer');
            $application = $this->lockApplication($id, $officer);
            $application->attendance_streak = $this->attendanceStreak($application);

            return $application;
        }, 3);
    }

    private function lockApplication(string $id, User $actor): stdClass
    {
        $associationId = DB::table('membership_applications')->where('id', $id)->firstOrFail(['association_id'])->association_id;
        $association = $this->access->lockAssociation($associationId, exclusive: true);
        $this->requireReviewer($actor, $association);

        return DB::table('membership_applications')->where('association_id', $associationId)
            ->where('id', $id)->lockForUpdate()->firstOrFail();
    }

    private function requireReviewer(User $actor, Association $association): void
    {
        if ($actor->staff_role === 'field_officer') {
            $this->access->requireStaffScope($actor, $association->id);

            return;
        }

        $this->access->requireOfficer($actor, $association->id, 'president', 'vice_president');
    }

    private function eligible(stdClass $application): bool
    {
        // Attendance is review information; verification is the approval prerequisite.
        return $application->status === 'verified';
    }

    private function attendanceStreak(stdClass $application): int
    {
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
            ->select(['meeting.status', 'meeting.finalized_at']);
        if (Schema::hasColumn('association_meetings', 'attendance_submitted_at')) {
            $meetings->addSelect('meeting.attendance_submitted_at');
        } else {
            $meetings->selectRaw('NULL as attendance_submitted_at');
        }
        if (Schema::hasColumn('meeting_attendance', 'present')) {
            $meetings->addSelect('attendance.present');
        } else {
            $meetings->selectRaw('CASE WHEN attendance.id IS NULL THEN 0 ELSE 1 END as present');
        }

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
        $attended = (bool) $meeting->present;
        $finalized = $meeting->status === 'finalized';
        if (! $attended || ! $finalized) {
            return false;
        }

        return Carbon::parse($meeting->finalized_at)->lte($cutoff)
            && ($meeting->attendance_submitted_at === null || Carbon::parse($meeting->attendance_submitted_at)->lte($cutoff));
    }

    private function accept(stdClass $application, User $actor, MembershipAcceptance $method): void
    {
        $membership = $this->createMembership($application);
        DB::table('membership_applications')->where('id', $application->id)->update([
            'status' => 'approved', 'decided_by' => $actor->id, 'decided_at' => AssociationMeetings::databaseInstant(now()),
            'membership_id' => $membership, 'acceptance_method' => $method->value,
        ]);
    }

    private function createMembership(stdClass $application): int|string
    {
        $this->requireNewMember($application);
        $fields = Arr::only((array) $application, [
            'association_id', 'first_name', 'middle_name', 'last_name', 'birth_date', 'contact_email',
            'contact_number', ...self::REGISTRY,
        ]);

        $fields += ['joined_on' => now('Asia/Manila')->toDateString()];
        if (Schema::getColumnType('memberships', 'id') === 'uuid') {
            $id = (string) Str::uuid7();
            DB::table('memberships')->insert($fields + ['id' => $id]);

            return $id;
        }

        return DB::table('memberships')->insertGetId($fields);
    }

    private function requireNewMember(stdClass $application, array $registration = []): void
    {
        if ($this->existingMember($application->association_id, $registration + (array) $application)) {
            throw ValidationException::withMessages(['application' => 'This application matches an existing roster entry.']);
        }
    }

    private function existingMember(int|string $associationId, array $details): bool
    {
        return Membership::query()->where('association_id', $associationId)
            ->where(function (Builder $query) use ($details): void {
                $query->whereRaw('LOWER(contact_email) = ?', [$details['contact_email']])
                    ->orWhereHas('user', fn (Builder $user) => $user->whereRaw('LOWER(email) = ?', [$details['contact_email']]));
                foreach (self::REGISTRY as $column) {
                    if (($details[$column] ?? null) !== null) {
                        $query->orWhere($column, $details[$column]);
                    }
                }
            })->exists();
    }
}
