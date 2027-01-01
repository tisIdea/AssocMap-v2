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
use Illuminate\Support\Facades\Crypt;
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

    private const DECISION_QUEUE_FIELDS = ['tracking_number'];

    private const VERIFICATION_QUEUE_FIELDS = ['contact_email', 'contact_number', 'decline_reason'];

    public function __construct(
        private AssociationWorkflowAccess $access,
        private MembershipEligibility $eligibility,
        private ApplicantNotifications $notifications,
    ) {}

    public function setOpen(User $actor, string $associationId, bool $open): void
    {
        DB::transaction(function () use ($actor, $associationId, $open): void {
            $president = $this->access->lockActor($actor, null);
            $association = $this->access->lockAssociation($associationId, exclusive: true);
            $this->access->requirePresident($president, $association->id);
            $previous = (bool) $association->membership_applications_open;
            $association->forceFill(['membership_applications_open' => $open])->save();
            if ($previous !== $open) {
                app(AuditRecorder::class)->record('membership.intake_changed', 'success', 'association', $associationId, ['open' => $previous], ['open' => $open], $president);
            }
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
            $this->eligibility->lockWrites();
            $today = now('Asia/Manila')->toDateString();
            validator($details, ['birth_date' => MembershipDemographics::adultBirthDateRules($today)], [
                'birth_date.before_or_equal' => MembershipDemographics::APPLICATION_AGE_MESSAGE,
            ])->validate();
            $match = $this->eligibility->assess(['user_id' => $userId] + $details, $today);
            if ($match['overlap']) {
                throw ValidationException::withMessages(['application' => MembershipEligibility::PUBLIC_UNAVAILABLE]);
            }

            $duplicate = DB::table('membership_applications')->where('association_id', $association->id)
                ->whereIn('status', ['submitted', 'returned', 'verified'])
                ->where(fn ($q) => $q->where('contact_email', $details['contact_email'])->orWhere('birth_date', $details['birth_date']))
                ->get(['contact_email', 'first_name', 'middle_name', 'last_name', 'suffix'])
                ->contains(fn ($row) => Str::lower($row->contact_email) === $details['contact_email'] || RosterIdentity::key((array) $row) === RosterIdentity::key($details));
            if ($duplicate) {
                throw ValidationException::withMessages(['application' => 'Contact the association about an existing application or roster entry.']);
            }
            $submitted = AssociationMeetings::databaseInstant(now());
            $id = UuidRecord::insert(DB::table('membership_applications'), Arr::except($details, 'consent') + [
                'association_id' => $association->id,
                'consented_at' => $submitted, 'submitted_at' => $submitted,
            ]);

            AccountAudit::lifecycle('application_submitted', null, application: $id);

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

            abort_unless((int) ($details['revision'] ?? 0) === $application->revision || (! isset($details['revision']) && $application->status === 'verified' && $application->revision === 1), 409);
            $this->eligibility->lockWrites();
            if (array_diff(array_keys($details), ['verified', 'revision', 'same_identity_reviewed', 'distinct_identity_reviewed', ...MembershipEligibility::REGISTRIES])) {
                throw ValidationException::withMessages(['application' => 'Return identity changes to the applicant for correction.']);
            }
            $registration = Arr::only($details, MembershipEligibility::REGISTRIES)
                + Arr::only($application->getAttributes(), MembershipEligibility::REGISTRIES);
            $registration += $this->confirmPendingIdentity($application, $details['same_identity_reviewed'] ?? null, $officer);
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
            abort_if($application->status === 'verified' && ! isset($details['revision']), 409);
            if ($match['review'] !== null || $application->distinct_identity_review !== null) {
                if (! Schema::hasColumn('membership_applications', 'distinct_identity_review')) {
                    throw ValidationException::withMessages(['application' => 'Distinct identity review requires the membership policy database update.']);
                }
                $registration['distinct_identity_review'] = $match['review'];
            }
            DB::table('membership_applications')->where('id', $id)->update($registration + [
                'revision' => $application->revision + 1, 'status' => 'verified', 'verified_by' => $officer->id, 'verified_at' => AssociationMeetings::databaseInstant(now()),
            ]);

            AccountAudit::lifecycle('application_verified', $officer->id, application: $id, changes: ['revision' => $application->revision, 'distinct_review' => $match['review'] !== null]);
            $application = MembershipApplication::query()->findOrFail($id);
            $accepted = $this->acceptIfEligible($application, $officer);
            if (! $accepted) {
                $this->notifications->decision($application, 'verified');
            }

            return ['id' => $application->id, 'status' => $accepted ? 'approved' : 'verified'];
        }, 3);
    }

    public function decide(User $actor, string $id, array $decision): array
    {
        return DB::transaction(function () use ($actor, $id, $decision): array {
            $reviewer = $this->access->lockActor($actor, 'field_officer');
            $application = $this->lockApplication($id, $reviewer);
            $status = $decision['decision'];
            abort_unless(in_array($status, ['returned', 'declined'], true) && in_array($application->status, ['submitted', 'verified'], true)
                && (int) $decision['revision'] === $application->revision, 409);
            $reason = trim($decision['decline_reason']);
            abort_if($reason === '', 422);
            $changes = $status === 'returned' ? ['verified_by' => null, 'verified_at' => null, 'distinct_identity_review' => null, 'correction_reason' => $reason] :
                ['decided_by' => $reviewer->id, 'decided_at' => AssociationMeetings::databaseInstant(now()), 'decline_reason' => $reason];
            DB::table('membership_applications')->where('id', $id)->update($changes + ['status' => $status, 'revision' => $application->revision + 1]);
            AccountAudit::lifecycle('application_'.$status, $reviewer->id, application: $id, reason: $reason, changes: ['from' => $application->status, 'revision' => $application->revision]);

            $this->notifications->decision($application, $status);

            return ['id' => $application->id, 'status' => $status];
        }, 3);
    }

    private function monitoredApplications(User $actor): Builder
    {
        $admin = $this->access->lockActor($actor, 'system_admin');

        return MembershipApplication::query()
            ->whereIn('association_id', Association::query()->visibleTo($admin)->select('id'))
            ->join('associations', 'associations.id', '=', 'membership_applications.association_id')
            ->select([...array_map(fn ($field) => 'membership_applications.'.$field, self::ATTENDANCE_QUEUE_FIELDS),
                'membership_applications.verified_at', 'associations.name as association_name']);
    }

    public function adminQueue(User $actor, array $filters): array
    {
        return DB::transaction(function () use ($actor, $filters) {
            $query = $this->monitoredApplications($actor);
            $associations = Association::query()->visibleTo($actor)->orderBy('name')->pluck('name', 'id');
            if (isset($filters['association'])) {
                abort_unless($associations->has($filters['association']), 404);
                $query->where('association_id', $filters['association']);
            }
            if (isset($filters['status'])) {
                $query->where('membership_applications.status', $filters['status']);
            }
            if (isset($filters['q'])) {
                $pattern = '%'.addcslashes($filters['q'], '\\%_').'%';
                $query->where(fn (Builder $names) => $names
                    ->whereRaw("concat_ws(' ', first_name, middle_name, last_name, suffix) ilike ?", [$pattern])
                    ->orWhereRaw("concat_ws(' ', first_name, last_name) ilike ?", [$pattern]));
            }
            $queue = $query->orderByDesc('membership_applications.submitted_at')->orderByDesc('membership_applications.id')
                ->paginate(25)->appends(Arr::except($filters, 'page'));

            return compact('queue', 'associations', 'filters');
        });
    }

    public function adminDetails(User $actor, string $id, array $filters, int $page): array
    {
        return DB::transaction(function () use ($actor, $id, $filters, $page) {
            $record = $this->monitoredApplications($actor)
                ->addSelect('membership_applications.consented_at', 'membership_applications.decided_at')->findOrFail($id);
            $attendance = null;
            if (ProjectSchema::membershipAttendanceAvailable()) {
                $this->loadProgress($record);
                $cutoff = $record->decided_at ?? AssociationMeetings::databaseInstant(now());
                $attendance = $this->attendanceHistory($record, $cutoff)->addSelect('meeting.starts_at', 'meeting.title')
                    ->paginate(10, ['*'], 'meetings', $page)->appends($filters)
                    ->through(fn (stdClass $meeting) => [
                        'title' => $meeting->title, 'starts_at' => $meeting->starts_at,
                        'outcome' => $this->attendanceOutcome($meeting, $cutoff),
                    ]);
            }
            $events = DB::table('account_lifecycle_events')->where('application_id', $id)
                ->whereIn('action', ['application_submitted', 'application_verified', 'application_returned',
                    'application_resubmitted', 'application_declined', 'application_accepted', 'application_withdrawn'])
                ->orderBy('created_at')->orderBy('id')->get(['action', 'created_at']);

            return compact('record', 'attendance', 'events');
        });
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
                    'membership_applications.tracking_number', 'membership_applications.consented_at',
                    'membership_applications.decided_at', 'membership_applications.encrypted_details',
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
            $this->access->requireSecretaryDuty($secretary, $association->id);

            $pending = MembershipApplication::query()->where('association_id', $association->id)
                ->whereIn('status', ['submitted', 'verified', 'returned']);

            return $this->queue($pending, self::ATTENDANCE_QUEUE_FIELDS);
        }, 3);
    }

    public function officerTrackingNumbers(User $actor, string $id): array
    {
        return DB::transaction(function () use ($actor, $id): array {
            $officer = $this->access->lockActor($actor, 'field_officer');
            $record = $this->lockApplication($id, $officer);
            abort_unless($record->tracking_number, 404);
            $history = app(ApplicantActions::class)->receiptHistory($record);
            AccountAudit::lifecycle('application_tracking_viewed', $officer->id, application: $id);

            return ['application' => $id, 'name' => $record->full_name, 'reference' => $record->tracking_number, 'history' => $history];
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
                $proposal = app(ApplicantActions::class)->metadata($application->encrypted_details)['pending_identity'] ?? [];
                $match = $this->applicationEligibility($application, $proposal);
                $application->membership_overlap = $match['overlap'];
                $application->distinct_identity_review_needed = $match['review'] !== null && $match['review'] !== $application->distinct_identity_review;
                $application->identity_update_required = $application->distinct_identity_review_needed
                    && ! Schema::hasColumn('membership_applications', 'distinct_identity_review');
            }

            return $application;
        }, 3);
    }

    private function confirmPendingIdentity(MembershipApplication $application, mixed $confirmation, User $officer): array
    {
        $details = app(ApplicantActions::class)->metadata($application->encrypted_details);
        if ($application->revision >= 2 && ! $details) {
            throw ValidationException::withMessages(['application' => 'The resubmitted details are unavailable. Return for correction.']);
        }
        $changes = $details['pending_identity'] ?? [];
        if (! $changes) {
            return [];
        }
        if (! in_array($confirmation, ['yes', 'on', 1, '1', true, 'true'], true)) {
            throw ValidationException::withMessages(['application' => 'Confirm the same applicant against the original evidence. A different person must apply separately.']);
        }
        $conflict = MembershipApplication::query()->where('association_id', $application->association_id)
            ->where('id', '<>', $application->id)->whereIn('status', ['submitted', 'returned', 'verified'])
            ->where('birth_date', $changes['birth_date'])->get(['first_name', 'middle_name', 'last_name', 'suffix'])
            ->contains(fn ($row) => RosterIdentity::key($row->getAttributes()) === RosterIdentity::key($changes));
        if ($conflict) {
            throw ValidationException::withMessages(['application' => 'An active application already exists for this person.']);
        }
        unset($details['pending_identity']);
        $fields = array_keys(array_diff_assoc($changes, $application->getAttributes()));
        $details['previous_identity'][$application->revision] = $application->only($fields);
        $changes['encrypted_details'] = Crypt::encryptString(json_encode(array_replace($details, $changes), JSON_THROW_ON_ERROR));
        AccountAudit::lifecycle('same_applicant_confirmed', $officer->id, application: $application->id,
            changes: ['fields' => $fields, 'revision' => $application->revision]);

        return $changes;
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
        $upcoming = in_array($application->status, ['submitted', 'verified', 'returned'], true)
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
            ->select(['meeting.status', 'meeting.finalized_at'])
            ->selectRaw("case when coalesce((select proposed_present from attendance_corrections where meeting_id=meeting.id and application_id=? and decision='approved' order by decided_at desc,id desc limit 1),attendance.id is not null) then meeting.id end as attendance_id", [$application->id]);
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
        AccountAudit::lifecycle('application_accepted', $actor->id, application: $application->id, member: $membership, changes: ['method' => $method->value]);
        DB::table('membership_applications')->where('id', $application->id)->update([
            'status' => 'approved', 'decided_by' => $actor->id, 'decided_at' => AssociationMeetings::databaseInstant(now()),
            'membership_id' => $membership, 'acceptance_method' => $method->value,
        ]);
        $this->notifications->decision($application, 'approved');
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
