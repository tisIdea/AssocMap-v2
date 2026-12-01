<?php

namespace App\Services;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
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

            $id = DB::table('membership_applications')->insertGetId(Arr::except($details, 'consent') + [
                'association_id' => $association->id,
                'consented_at' => now(),
            ]);

            return ['id' => $id, 'status' => 'submitted'];
        }, 3);
    }

    public function verify(User $actor, string $id, array $details): array
    {
        return DB::transaction(function () use ($actor, $id, $details): array {
            $officer = $this->access->lockActor($actor, 'field_officer');
            $application = $this->lockApplication($id, $officer);
            $this->requireStatus($application, 'submitted');

            $registration = Arr::only($details, self::REGISTRY) + Arr::only((array) $application, self::REGISTRY);
            $this->requireNewMember($application, $registration);
            DB::table('membership_applications')->where('id', $id)->update($registration + [
                'status' => 'verified', 'verified_by' => $officer->id, 'verified_at' => now(),
            ]);

            return ['id' => $application->id, 'status' => 'verified'];
        }, 3);
    }

    public function decide(User $actor, string $id, array $decision): array
    {
        return DB::transaction(function () use ($actor, $id, $decision): array {
            $president = $this->access->lockActor($actor, null);
            $application = $this->lockApplication($id, $president);
            $status = $decision['decision'];
            if ($application->status === $status) {
                return ['id' => $application->id, 'status' => $status];
            }

            $this->requireStatus($application, 'verified');
            $membershipId = $status === 'approved' ? $this->createMembership($application) : null;
            DB::table('membership_applications')->where('id', $id)->update([
                'status' => $status, 'decided_by' => $president->id, 'decided_at' => now(), 'membership_id' => $membershipId,
                'decline_reason' => $status === 'declined' ? $decision['decline_reason'] : null,
            ]);

            return ['id' => $application->id, 'status' => $status];
        }, 3);
    }

    public function reviewQueue(User $actor, string $associationId): array
    {
        return DB::transaction(function () use ($actor, $associationId): array {
            $viewer = $this->access->lockActor($actor, 'field_officer', null);
            $association = $this->access->lockAssociation($associationId);
            $this->requireReviewer($viewer, $association->id);

            return DB::table('membership_applications')->where('association_id', $association->id)
                ->when($viewer->staff_role === null, fn ($query) => $query->where('status', '<>', 'submitted'))
                ->orderByDesc('id')->paginate(25)->toArray();
        }, 3);
    }

    private function lockApplication(string $id, User $actor): stdClass
    {
        $associationId = DB::table('membership_applications')->where('id', $id)->firstOrFail(['association_id'])->association_id;
        $this->access->lockAssociation($associationId, exclusive: true);
        $this->requireReviewer($actor, $associationId);

        return DB::table('membership_applications')->where('association_id', $associationId)
            ->where('id', $id)->lockForUpdate()->firstOrFail();
    }

    private function requireReviewer(User $actor, int $associationId): void
    {
        if ($actor->staff_role === 'field_officer') {
            $this->access->requireStaffScope($actor, $associationId);

            return;
        }

        $this->access->requirePresident($actor, $associationId);
    }

    private function requireStatus(stdClass $application, string $status): void
    {
        if ($application->status !== $status) {
            throw ValidationException::withMessages(['application' => 'The application is not at the required review step.']);
        }
    }

    private function createMembership(stdClass $application): int
    {
        $this->requireNewMember($application);
        $fields = Arr::only((array) $application, [
            'association_id', 'first_name', 'middle_name', 'last_name', 'birth_date', 'contact_email',
            'contact_number', ...self::REGISTRY,
        ]);

        return DB::table('memberships')->insertGetId($fields + ['joined_on' => now('Asia/Manila')->toDateString()]);
    }

    private function requireNewMember(stdClass $application, array $registration = []): void
    {
        if ($this->existingMember($application->association_id, $registration + (array) $application)) {
            throw ValidationException::withMessages(['application' => 'This application matches an existing roster entry.']);
        }
    }

    private function existingMember(int $associationId, array $details): bool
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
