<?php

namespace App\Services;

use App\Models\Association;
use App\Models\Barangay;
use App\Models\FieldAssignment;
use App\Models\Membership;
use App\Models\OfficerTerm;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AssociationRegistrationService
{
    public function __construct(
        private AssociationRosterService $roster,
        private AssociationRegistrationReferences $references,
        private AssociationWorkflowAccess $access,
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

    public function importPending(User $actor, string $associationId, array $rows, array $selection): void
    {
        DB::transaction(function () use ($actor, $associationId, $rows, $selection): void {
            $current = $this->access->lockActor($actor, 'field_officer');
            $association = $this->access->lockAssociation($associationId, exclusive: true);
            $this->access->lockStaffAssignment($current, $associationId);
            abort_unless($association->initial_roster_pending, 409, 'The initial roster has already been imported.');

            $this->serializeRosterImports();
            $today = now('Asia/Manila')->toDateString();
            $members = $this->roster->approvedMembers($rows, $selection['approved_rows'], $selection['reviewed_rows'] ?? [], $today);
            $this->saveApprovedRoster($association, $members, null, $today);
            $association->initial_roster_pending = false;
            $association->save();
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
            $this->serializeRosterImports();
            $members = $this->roster->approvedMembers($approval->previewRows, $approval->approvedRows, $approval->reviewedRows, $today);
            $this->requireApprovedPresident($members, $presidentRow);
        }

        $slot = $this->availableOfficerSlot($officer, $today);
        $association = $this->createAssociation($data, $currentActor, $today, $approval === null);
        $this->references->save($association, $data, $attachmentPath);
        $this->createFirstAssignment($association, $officer, $slot, $today);

        if ($approval !== null) {
            $president = $this->saveApprovedRoster($association, $members, $presidentRow, $today);
            $this->appointInitialPresident($association, $president, $currentActor, $today);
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

    private function serializeRosterImports(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Serialize establishment imports so cross-association review checks see prior commits.
        DB::select('SELECT pg_catalog.pg_advisory_xact_lock(?, ?)', [1095978320, 1]);
    }

    private function requireApprovedPresident(array $members, int|string|null $presidentRow): void
    {
        if ($presidentRow === null) {
            return;
        }

        $approvedRows = array_map('strval', array_column($members, 'row'));
        if (! in_array((string) $presidentRow, $approvedRows, true)) {
            throw ValidationException::withMessages(['president_row' => 'The President must be in the approved roster.']);
        }
    }

    private function availableOfficerSlot(User $officer, string $today): int
    {
        // An open-ended first assignment must avoid current and future bookings.
        $occupiedSlots = FieldAssignment::query()->where('field_officer_id', $officer->id)
            ->where(function ($query) use ($today) {
                $query->whereNull('ends_on')->orWhere('ends_on', '>', $today);
            })->pluck('capacity_slot')->all();
        $availableSlots = array_values(array_diff(range(1, 4), $occupiedSlots));

        if ($availableSlots === []) {
            throw ValidationException::withMessages([
                'field_officer_id' => 'This officer has no slot available for the full assignment period.',
            ]);
        }

        return $availableSlots[0];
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
        array $members,
        int|string|null $presidentRow,
        string $today,
    ): ?Membership {
        [$rows, $presidentData] = $this->prepareRosterRows($association, $members, $presidentRow, $today);

        foreach (array_chunk($rows, 250) as $chunk) {
            DB::table('memberships')->insert(array_map(fn (array $row) => ['id' => (string) Str::uuid7()] + $row, $chunk));
        }

        if ($presidentData === null) {
            return null;
        }

        $membership = new Membership;
        $membership->forceFill($presidentData)->save();

        return $membership;
    }

    private function prepareRosterRows(
        Association $association,
        array $members,
        int|string|null $presidentRow,
        string $today,
    ): array {
        $rows = [];
        $presidentData = null;
        foreach ($members as $member) {
            $memberData = array_intersect_key($member['data'], AssociationRosterService::COLUMNS)
                + ['association_id' => $association->id, 'user_id' => null, 'joined_on' => $today];

            if ((string) $member['row'] === (string) $presidentRow) {
                $presidentData = $memberData;

                continue;
            }

            $rows[] = $memberData;
        }

        return [$rows, $presidentData];
    }

    private function appointInitialPresident(Association $association, ?Membership $membership, User $actor, string $today): void
    {
        if ($membership === null) {
            return;
        }

        $term = new OfficerTerm;
        $term->association_id = $association->id;
        $term->membership_id = $membership->id;
        $term->position = 'president';
        $term->setAttribute('starts_on', $today);
        $term->appointed_by = $actor->id;
        $term->save();
    }
}
