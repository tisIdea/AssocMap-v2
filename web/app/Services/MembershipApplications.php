<?php

namespace App\Services;

use App\Models\Association;
use App\Models\MembershipApplication;
use App\Models\User;
use App\Support\ProjectSchema;
use App\Support\RosterIdentity;
use App\Support\UuidRecord;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class MembershipApplications
{
    private const ATTENDANCE_QUEUE_FIELDS = [
        'id', 'association_id', 'first_name', 'middle_name', 'last_name', 'suffix', 'status', 'submitted_at',
    ];

    private const DECISION_QUEUE_FIELDS = ['tracking_number', 'decline_reason'];

    private const VERIFICATION_QUEUE_FIELDS = ['contact_email', 'contact_number'];

    public function __construct(
        private AssociationWorkflowAccess $access,
        private MembershipEligibility $eligibility,
    ) {}

    public function setOpen(User $actor, string $associationId, bool $open): void
    {
        DB::transaction(function () use ($actor, $associationId, $open): void {
            $president = $this->access->lockActor($actor, null);
            $association = $this->access->lockAssociation($associationId, exclusive: true);
            $this->access->requirePresident($president, $association->id);
            $association->forceFill(['membership_applications_open' => $open])->save();
        }, 3);
    }

    public function submit(string $associationId, array $details, ?string $userId = null): array
    {
        return DB::transaction(function () use ($associationId, $details, $userId): array {
            $association = $this->access->lockAssociation($associationId, exclusive: true);
            if (! $association->membership_applications_open) {
                throw ValidationException::withMessages(['application' => 'This association is closed to new applications.']);
            }

            $details['contact_email'] = Str::lower($details['contact_email']);
            $duplicate = DB::table('membership_applications')->where('association_id', $association->id)
                ->where('contact_email', $details['contact_email'])->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['application' => 'Contact the association about an existing application or roster entry.']);
            }
            $this->eligibility->lockWrites();
            $today = now('Asia/Manila')->toDateString();
            validator($details, ['birth_date' => MembershipDemographics::adultBirthDateRules($today)], [
                'birth_date.before_or_equal' => MembershipDemographics::APPLICATION_AGE_MESSAGE,
            ])->validate();
            $match = $this->eligibility->assess(['user_id' => $userId] + $details, $today);
            if ($match['overlap']) {
                throw ValidationException::withMessages(['application' => MembershipEligibility::PUBLIC_UNAVAILABLE]);
            }

            $submitted = AssociationMeetings::databaseInstant(now());
            $id = UuidRecord::insert(DB::table('membership_applications'), Arr::except($details, 'consent') + [
                'association_id' => $association->id,
                'consented_at' => $submitted, 'submitted_at' => $submitted,
            ]);

            return ['id' => $id, 'status' => 'submitted'];
        }, 3);
    }

    public function verify(User $actor, string $id, array $details): array
    {
        return DB::transaction(function () use ($actor, $id, $details): array {
            $officer = $this->access->lockActor($actor, 'field_officer');
            $application = $this->lockApplication($id, $officer);
            if (! in_array($application->status, ['submitted', 'verified'], true)) {
                throw ValidationException::withMessages(['application' => 'The application is not at the required review step.']);
            }

            $this->eligibility->lockWrites();
            $registration = Arr::only($details, MembershipEligibility::REGISTRIES)
                + Arr::only($application->getAttributes(), MembershipEligibility::REGISTRIES);
            $match = $this->applicationEligibility($application, $registration);
            if ($application->status === 'verified' && $match['review'] === $application->distinct_identity_review && ! $match['overlap']) {
                throw ValidationException::withMessages(['application' => 'The application is already verified.']);
            }
            if ($match['overlap']) {
                throw ValidationException::withMessages(['application' => MembershipEligibility::OVERLAP]);
            }
            if ($match['review'] !== null && ! in_array($details['distinct_identity_reviewed'] ?? null, ['yes', 'on', 1, '1', true, 'true'], true)) {
                throw ValidationException::withMessages(['application' => MembershipEligibility::REVIEW]);
            }
            if ($match['review'] !== null || $application->distinct_identity_review !== null) {
                if (! Schema::hasColumn('membership_applications', 'distinct_identity_review')) {
                    throw ValidationException::withMessages(['application' => 'Distinct identity review requires the membership policy database update.']);
                }
                $registration['distinct_identity_review'] = $match['review'];
            }
            DB::table('membership_applications')->where('id', $id)->update($registration + [
                'status' => 'verified', 'verified_by' => $officer->id, 'verified_at' => AssociationMeetings::databaseInstant(now()),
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

    public function assignedQueue(User $actor, array $filters): array
    {
        return DB::transaction(function () use ($actor, $filters): array {
            $officer = $this->access->lockActor($actor, 'field_officer');
            $scope = Association::query()->visibleTo($officer);
            $associations = (clone $scope)->orderBy('name')->pluck('name', 'id');
            if (isset($filters['association'])) {
                abort_unless($associations->has($filters['association']), 404);
                $scope->whereKey($filters['association']);
            }

            $query = MembershipApplication::query()->whereIn('association_id', $scope->select('id'))
                ->join('associations', 'associations.id', '=', 'membership_applications.association_id')
                ->join('barangays', 'barangays.id', '=', 'associations.barangay_id')
                ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id');
            if (isset($filters['status'])) {
                $query->where('membership_applications.status', $filters['status']);
            }
            if (isset($filters['q'])) {
                $pattern = '%'.addcslashes($filters['q'], '\\%_').'%';
                $query->where(fn (Builder $names) => $names->whereLike('associations.name', $pattern)
                    ->orWhereRaw("concat_ws(' ', first_name, middle_name, last_name, suffix) ilike ?", [$pattern])
                    ->orWhereRaw("concat_ws(' ', first_name, last_name) ilike ?", [$pattern]));
            }

            $queue = $query->orderByDesc('membership_applications.submitted_at')->orderByDesc('membership_applications.id')
                ->paginate(25, [
                    ...array_map(fn ($field) => 'membership_applications.'.$field, self::ATTENDANCE_QUEUE_FIELDS),
                    'membership_applications.consented_at', 'membership_applications.decided_at', 'membership_applications.encrypted_details',
                    'associations.name as association_name', 'barangays.name as barangay', 'municipalities.name as municipality',
                ])->appends(Arr::except($filters, 'page'));
            $this->addAttendanceProgress($queue);

            return compact('queue', 'associations', 'filters');
        }, 3);
    }

    private function addAttendanceProgress(LengthAwarePaginator $queue): void
    {
        if ($queue->isEmpty()) {
            return;
        }

        $batch = null;
        $now = AssociationMeetings::databaseInstant(now());
        if (ProjectSchema::membershipAttendanceAvailable()) {
            foreach ($queue as $application) {
                $recent = $this->progressQuery($application, $application->decided_at ?? $now)
                    ->selectRaw('cast(? as varchar) as applicant_key', [$application->id]);
                $batch = $batch ? $batch->unionAll($recent) : $recent;
            }
        }
        $history = $batch ? DB::query()->fromSub($batch, 'recent')->orderBy('gaps')
            ->orderByDesc('starts_at')->orderByDesc('id')->get()->groupBy('applicant_key') : collect();
        foreach ($queue as $application) {
            $this->setProgress($application, $history->get($application->id, []));
        }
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
            $application->association_name = Association::query()->whereKey($application->association_id)->value('name');
            $this->loadProgress($application);
            if (in_array($application->status, ['submitted', 'verified'], true)) {
                $match = $this->applicationEligibility($application);
                $application->membership_overlap = $match['overlap'];
                $application->distinct_identity_review_needed = $match['review'] !== null && $match['review'] !== $application->distinct_identity_review;
                $application->identity_update_required = $application->distinct_identity_review_needed
                    && ! Schema::hasColumn('membership_applications', 'distinct_identity_review');
            }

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
            $this->access->lockStaffAssignment($actor, $association->id);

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
        if (! $this->eligible($application)) {
            return false;
        }

        try {
            DB::transaction(fn () => $this->accept($application, $trigger, MembershipAcceptance::Automatic));
        } catch (ValidationException $exception) {
            if (! isset($exception->errors()['application'])) {
                throw $exception;
            }

            return false;
        }

        return true;
    }

    private function eligible(MembershipApplication $application): bool
    {
        if ($application->status !== 'verified') {
            return false;
        }
        $this->loadProgress($application);

        return ! $application->attendance_pending && $application->attendance_streak === 3;
    }

    private function queue(Builder $applications, array $fields): LengthAwarePaginator
    {
        $queue = $applications->orderByDesc('id')->paginate(25, [...$fields, 'consented_at', 'decided_at']);
        $this->addAttendanceProgress($queue);
        foreach ($queue as $application) {
            unset($application->consented_at, $application->decided_at);
        }

        return $queue->withQueryString();
    }

    private function loadProgress(MembershipApplication $application): void
    {
        $cutoff = $application->decided_at ?? AssociationMeetings::databaseInstant(now());
        $this->setProgress($application, ProjectSchema::membershipAttendanceAvailable()
            ? $this->progressQuery($application, $cutoff)->get() : []);
    }

    private function progressQuery(MembershipApplication $application, string $cutoff): QueryBuilder
    {
        // Count unresolved meetings chronologically before limiting to the last three usable results.
        $history = $this->attendanceHistory($application, $cutoff)->reorder()
            ->addSelect('meeting.starts_at', 'meeting.id')
            ->selectRaw("sum(case when meeting.status = 'finalized' and meeting.finalized_at <= ? then 0 else 1 end)
                over (order by meeting.starts_at, meeting.id) as gaps", [$cutoff]);

        return DB::query()->fromSub($history, 'history')
            ->selectRaw('history.*, max(gaps) over () as pending_count')
            ->orderBy('gaps')->orderByDesc('starts_at')->orderByDesc('id')->limit(3);
    }

    private function setProgress(MembershipApplication $application, iterable $rows): void
    {
        $streak = 0;
        $pending = false;
        foreach ($rows as $meeting) {
            $pending = $meeting->pending_count > 0;
            if ($meeting->gaps > 0 || $meeting->attendance_id === null) {
                break;
            }
            $streak++;
        }
        $application->attendance_streak = $streak;
        $application->attendance_pending = $pending;
    }

    public function trackingAttendance(MembershipApplication $application): ?array
    {
        if (! ProjectSchema::membershipAttendanceAvailable()) {
            return null;
        }

        $cutoff = $application->decided_at ?? AssociationMeetings::databaseInstant(now());
        $this->setProgress($application, $this->progressQuery($application, $cutoff)->get());
        $history = $this->attendanceHistory($application, $cutoff)
            ->addSelect('meeting.starts_at', 'meeting.title')->limit(10)->get();
        $upcoming = in_array($application->status, ['submitted', 'verified'], true)
            ? $this->qualifyingMeetings($application)->where('meeting.status', 'scheduled')
                ->where('meeting.starts_at', '>', $cutoff)->orderBy('meeting.starts_at')->orderBy('meeting.id')
                ->limit(5)->get(['meeting.title', 'meeting.starts_at', 'meeting.location'])
            : collect();

        return [
            'streak' => $application->attendance_streak,
            'pending' => $application->attendance_pending,
            'history' => $history->map(fn (stdClass $meeting) => [
                'title' => $meeting->title,
                'starts_at' => Carbon::parse($meeting->starts_at)->utc()->toIso8601String(),
                'outcome' => $this->attendanceOutcome($meeting, $cutoff),
            ]),
            'upcoming' => $upcoming->map(fn (stdClass $meeting) => [
                'title' => $meeting->title,
                'starts_at' => Carbon::parse($meeting->starts_at)->utc()->toIso8601String(),
                'location' => $meeting->location,
            ]),
        ];
    }

    private function qualifyingMeetings(MembershipApplication $application): QueryBuilder
    {
        return DB::table('association_meetings as meeting')
            ->where('meeting.association_id', $application->association_id)
            ->where('meeting.qualifies_for_membership', true)
            ->where('meeting.starts_at', '>', $application->submitted_at ?? $application->consented_at)
            ->when($application->decided_at, fn (QueryBuilder $query, $decision) => $query
                ->where(fn ($created) => $created->whereNull('meeting.created_at')->orWhere('meeting.created_at', '<=', $decision))
                ->where(fn ($state) => $state->where('meeting.status', '<>', 'cancelled')->orWhere('meeting.updated_at', '>', $decision)),
                fn (QueryBuilder $query) => $query->where('meeting.status', '<>', 'cancelled'));
    }

    private function attendanceHistory(MembershipApplication $application, string $cutoff): QueryBuilder
    {
        return $this->qualifyingMeetings($application)
            ->leftJoin('meeting_attendance as attendance', function ($join) use ($application): void {
                $join->on('attendance.meeting_id', '=', 'meeting.id')->where('attendance.application_id', $application->id);
            })
            ->where('meeting.starts_at', '<=', $cutoff)
            ->orderByDesc('meeting.starts_at')->orderByDesc('meeting.id')
            ->select(['meeting.status', 'meeting.finalized_at', 'attendance.id as attendance_id']);
    }

    private function attendanceOutcome(stdClass $meeting, string $cutoff): string
    {
        if ($meeting->status !== 'finalized' || Carbon::parse($meeting->finalized_at)->gt($cutoff)) {
            return 'pending';
        }

        return $meeting->attendance_id === null ? 'missed' : 'attended';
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
        $this->eligibility->lockWrites();
        $today = now('Asia/Manila')->toDateString();
        $fields = Arr::only($application->getAttributes(), [
            'association_id', 'first_name', 'middle_name', 'last_name', 'suffix', 'birth_date', 'contact_email',
            'contact_number', ...MembershipEligibility::REGISTRIES,
        ]);
        $this->eligibility->requireEligible($fields, $today, field: 'application', reviewed: $application->distinct_identity_review);

        try {
            return UuidRecord::insert(DB::table('memberships'), $fields + RosterIdentity::columns($fields) + ['joined_on' => $today]);
        } catch (QueryException $exception) {
            if (! MembershipEligibility::isDatabaseOverlap($exception)) {
                throw $exception;
            }
            throw ValidationException::withMessages(['application' => MembershipEligibility::OVERLAP]);
        }
    }

    private function applicationEligibility(MembershipApplication $application, array $registration = []): array
    {
        return $this->eligibility->assess($registration + $application->getAttributes(), now('Asia/Manila')->toDateString());
    }
}
