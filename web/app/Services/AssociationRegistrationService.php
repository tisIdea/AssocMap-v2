<?php

namespace App\Services;

use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\AssociationRole;
use App\Models\Barangay;
use App\Models\FieldAssignment;
use App\Models\User;
use App\Support\RosterIdentity;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AssociationRegistrationService
{
    public function __construct(
        private AssociationRosterService $roster,
        private MembershipEligibility $eligibility,
        private AssociationRegistrationReferences $references,
        private AssociationWorkflowAccess $access,
        private AccountAudit $audit,
    ) {}

    /**
     * @param  array{approved_rows: array, reviewed_rows?: array, president_row?: int|string|null}  $selection
     */
    public function register(
        User $actor,
        array $data,
        array $previewRows,
        array $selection,
    ): Association {
        $approval = new AssociationRosterApproval(
            $previewRows,
            $selection['approved_rows'],
            $selection['reviewed_rows'] ?? [],
            $selection['president_row'] ?? null,
        );

        return $this->persistRegistration($actor, $data, $approval);
    }

    public function registerPending(User $actor, array $data): Association
    {
        return $this->persistRegistration($actor, $data, null);
    }

    public function importPending(User $actor, string $associationId, array $rows, array $selection): array
    {
        return DB::transaction(function () use ($actor, $associationId, $rows, $selection): array {
            $current = $this->access->lockActor($actor, 'field_officer');
            $association = $this->access->lockAssociation($associationId, exclusive: true);
            $this->access->lockStaffAssignment($current, $associationId);
            abort_unless($association->initial_roster_pending, 409, 'The initial roster has already been imported.');

            $this->eligibility->lockWrites();
            $today = now('Asia/Manila')->toDateString();
            $approval = $this->roster->approvedMembers($rows, $selection['approved_rows'], $selection['reviewed_rows'] ?? [], $today, $association->id);
            $this->saveApprovedRoster($association, $current, $approval['members'], count($rows), $today);
            $association->initial_roster_pending = false;
            $association->save();

            return $approval['position_errors'];
        }, 3);
    }

    private function persistRegistration(User $actor, array $data, ?AssociationRosterApproval $approval): Association
    {
        return $this->references->withAttachment(
            $data['registration_attachment'] ?? null,
            fn (?string $path) => DB::transaction(
                fn () => $this->saveRegistration($actor, $data, $approval, $path),
                3,
            ),
        );
    }

    private function saveRegistration(User $actor, array $data, ?AssociationRosterApproval $approval, ?string $attachmentPath): Association
    {
        [$currentActor, $officer] = $this->lockRegistrationUsers($actor, $data['field_officer_id']);
        $this->requireMatchingBarangay($data);
        $today = now('Asia/Manila')->toDateString();
        $members = [];
        $presidentRow = $approval?->presidentRow;
        if ($approval !== null) {
            $this->eligibility->lockWrites();
            $result = $this->roster->approvedMembers($approval->previewRows, $approval->approvedRows, $approval->reviewedRows, $today);
            $members = $this->applyPresidentSelection($result['members'], $presidentRow);
        }

        $slot = FieldAssignment::availableSlot($officer, $today)
            ?? throw ValidationException::withMessages(['field_officer_id' => 'This officer has no slot available for the full assignment period.']);
        $association = $this->createAssociation($data, $currentActor, $today, $approval === null);
        $this->references->save($association, $data, $attachmentPath);
        $this->createFirstAssignment($association, $officer, $slot, $today);
        app(AuditRecorder::class)->record('association.established', 'success', 'association', $association->id, after: ['field_officer_id' => $officer->id], actor: $currentActor);

        if ($approval !== null) {
            $this->saveApprovedRoster($association, $currentActor, $members, count($approval->previewRows), $today);
        }

        return $association;
    }

    private function lockRegistrationUsers(User $actor, string $officerId): array
    {
        $users = User::query()
            ->whereKey([$actor->getKey(), $officerId])
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $currentActor = $users->get($actor->getKey());

        if (! $this->hasActiveRole($currentActor, 'system_admin')) {
            throw new AuthorizationException('System Administrator access is required.');
        }

        $officer = $users->get($officerId);
        if (! $this->hasActiveRole($officer, 'field_officer')) {
            throw ValidationException::withMessages(['field_officer_id' => 'Select an active Field Officer.']);
        }

        return [$currentActor, $officer];
    }

    private function hasActiveRole(?User $user, string $role): bool
    {
        if ($user === null) {
            return false;
        }

        if (! $user->is_active) {
            return false;
        }

        return $user->staff_role === $role;
    }

    private function requireMatchingBarangay(array $data): void
    {
        $barangay = Barangay::query()->inCebuMunicipality($data['municipality_id'])->sharedLock()->find($data['barangay_id']);
        if ($barangay === null) {
            throw ValidationException::withMessages(['barangay_id' => 'Select a barangay in the selected Cebu municipality.']);
        }
    }

    private function applyPresidentSelection(array $members, int|string|null $presidentRow): array
    {
        if ($presidentRow === null) {
            return $members;
        }

        $approvedRows = array_map('strval', array_column($members, 'row'));
        $index = array_search((string) $presidentRow, $approvedRows, true);
        if ($index === false) {
            throw ValidationException::withMessages(['president_row' => 'The President must be in the approved roster.']);
        }
        $current = AssociationPosition::from($members[$index]['position_code']);
        if ($current === AssociationPosition::President) {
            return $members;
        }
        if ($current !== AssociationPosition::Member || in_array(AssociationPosition::President->value, array_column($members, 'position_code'), true)) {
            throw ValidationException::withMessages(['president_row' => 'The President selection conflicts with positions specified in the CSV.']);
        }

        $members[$index]['position_code'] = AssociationPosition::President->value;

        return $members;
    }

    private function createAssociation(array $data, User $actor, string $today, bool $pending): Association
    {
        $association = new Association;
        $association->name = trim($data['name']);
        $association->acronym = $data['acronym'] ?? null;
        $association->barangay_id = $data['barangay_id'];
        $association->established_on = $data['established_on'] ?? null;
        $association->setAttribute('coverage_from', $today);
        $association->created_by = $actor->id;
        if ($pending) {
            $association->initial_roster_pending = true;
        }
        $association->save();

        return $association;
    }

    private function createFirstAssignment(Association $association, User $officer, int $slot, string $today): void
    {
        $assignment = new FieldAssignment;
        $assignment->association_id = $association->id;
        $assignment->field_officer_id = $officer->id;
        $assignment->capacity_slot = $slot;
        $assignment->setAttribute('starts_on', $today);
        $assignment->save();
    }

    private function saveApprovedRoster(
        Association $association,
        User $actor,
        array $members,
        int $rowCount,
        string $today,
    ): void {
        $roles = AssociationRole::query()->pluck('id', 'code')->all();
        $rows = $this->prepareRosterRows($association, $members, $roles, $today);

        try {
            foreach (array_chunk($rows, 250) as $chunk) {
                DB::table('memberships')->insert($chunk);
            }
        } catch (QueryException $exception) {
            if (! MembershipEligibility::isDatabaseOverlap($exception)) {
                throw $exception;
            }
            throw ValidationException::withMessages(['approved_rows' => MembershipEligibility::OVERLAP]);
        }

        $terms = $this->recordOfficerTerms($rows, $actor, $today);
        app(AuditRecorder::class)->record('association.roster_imported', 'success', 'association', $association->id, after: ['rows_created' => count($rows), 'rows_skipped' => $rowCount - count($rows)], actor: $actor);
        $this->audit->record('roster_imported', $actor->id, [
            'actor_id' => $actor->id,
            'association_id' => $association->id,
            'rows_created' => count($rows),
            'rows_updated' => 0,
            'rows_skipped' => $rowCount - count($rows),
            'position_assignments' => array_count_values(array_column($terms, 'position')),
        ]);
    }

    private function prepareRosterRows(
        Association $association,
        array $members,
        array $roles,
        string $today,
    ): array {
        $rows = [];
        $fields = array_diff_key(AssociationRosterService::COLUMNS, ['position' => true]);
        foreach ($members as $member) {
            $id = (string) Str::uuid7();
            $position = $member['position_code'];
            $rows[] = array_intersect_key($member['data'], $fields) + RosterIdentity::columns($member['data']) + [
                'id' => $id, 'association_id' => $association->id, 'joined_on' => $today,
                'association_role_id' => $roles[$position], 'association_role_set' => true,
                'position' => $position,
                'association_role_starts_on' => $position === AssociationPosition::Member->value ? null : $today,
            ];
        }

        return $rows;
    }

    private function recordOfficerTerms(array $rows, User $actor, string $today): array
    {
        $officers = array_filter($rows, fn (array $row) => $row['position'] !== AssociationPosition::Member->value);
        $terms = array_map(fn (array $row) => [
            'id' => (string) Str::uuid7(),
            'association_id' => $row['association_id'],
            'membership_id' => $row['id'],
            'position' => $row['position'],
            'starts_on' => $today,
            'appointed_by' => $actor->id,
        ], $officers);

        if ($terms !== []) {
            DB::table('officer_terms')->insert($terms);
            foreach ($terms as $term) {
                app(AuditRecorder::class)->record('association.officer_appointed', 'success', 'membership', $term['membership_id'],
                    after: ['position' => $term['position']], actor: $actor);
            }
        }

        return $terms;
    }
}
