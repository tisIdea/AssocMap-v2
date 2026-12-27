<?php

namespace App\Services;

use App\Models\Membership;
use App\Support\RosterIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MembershipEligibility
{
    public const OVERLAP = 'This person already has an active association membership. The existing membership must end before joining another association.';

    public const REVIEW = 'A roster identity needs authorized review. Confirm the person’s identity with supporting records before continuing.';

    public const PUBLIC_UNAVAILABLE = 'We could not confirm eligibility. Contact the association for help with your application.';

    public const REGISTRIES = ['fishr_number', 'rsbsa_number'];

    private const NAME_EXPRESSION = "LOWER(TRIM(first_name)) || '|' || LOWER(TRIM(last_name))";

    public function lockWrites(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_catalog.pg_advisory_xact_lock(?, ?)', [1095978320, 1]);
        }
    }

    public function assess(array $person, string $start, ?string $end = null, ?string $except = null): array
    {
        $identity = $this->identity($person);

        return $this->assessAgainst($identity, $this->candidates([$identity], $start, $end, $except));
    }

    /** All imported rows have the same open-ended period. */
    public function assessRoster(array $people, string $start): array
    {
        if ($people === []) {
            return [];
        }

        $identities = array_map($this->identity(...), $people);
        $candidates = $this->candidates($identities, $start);

        return array_map(fn (array $identity) => $this->assessAgainst($identity, $candidates), $identities);
    }

    public function requireEligible(
        array $person,
        string $start,
        ?string $end = null,
        ?string $except = null,
        string $field = 'membership',
        ?string $reviewed = null,
        ?string $privateMessage = null,
    ): void {
        $result = $this->assess($person, $start, $end, $except);
        if ($result['overlap']) {
            throw ValidationException::withMessages([$field => $privateMessage ?? self::OVERLAP]);
        }
        if ($result['review'] !== null && $except && $reviewed === null) {
            // FO clearance predates the account link. Never ignore the UUID overlap check above.
            $clearance = DB::table('membership_applications')->where('membership_id', $except)
                ->where('status', 'approved')->value('distinct_identity_review');
            if ($clearance && hash_equals($clearance, (string) $this->assess(['user_id' => null] + $person, $start, $end, $except)['review'])) {
                return;
            }
        }
        if ($result['review'] !== null && $result['review'] !== $reviewed) {
            throw ValidationException::withMessages([$field => $privateMessage ?? self::REVIEW]);
        }
    }

    public static function registryNumber(?string $number): ?string
    {
        $normalized = strtolower(trim($number ?? '', ' '));

        return $normalized === '' ? null : $normalized;
    }

    public function hasOtherRegistryAccount(array $person, ?string $userId): bool
    {
        $numbers = array_filter(array_map(
            self::registryNumber(...),
            array_intersect_key($person, array_flip(self::REGISTRIES)),
        ), 'filled');
        $canonical = filled($person['birth_date'] ?? null) && filled($person['identity_key'] ?? null);
        if ($numbers === [] && ! $canonical) {
            return false;
        }

        return Membership::query()->whereNotNull('user_id')
            ->when($userId !== null, fn (Builder $query) => $query->where('user_id', '<>', $userId))
            ->where(function (Builder $query) use ($numbers, $canonical, $person): void {
                if ($canonical) {
                    $query->where('identity_key', $person['identity_key'])->where('birth_date', $person['birth_date']);
                }
                foreach ($numbers as $column => $number) {
                    $query->orWhereRaw($this->registryExpression($column).' = ?', [$number]);
                }
            })->exists();
    }

    public static function isDatabaseOverlap(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23P01'
            && str_contains($exception->errorInfo[2] ?? '', '"memberships_identity_overlap_');
    }

    public function withoutCurrentConflicts(Builder $memberships, string $date): Builder
    {
        return $memberships->whereNotExists(function (QueryBuilder $query) use ($date): void {
            $query->selectRaw('1')->from('memberships as other')
                ->whereColumn('other.id', '<>', 'memberships.id')
                ->where('other.joined_on', '<=', $date)
                ->where(fn (QueryBuilder $period) => $period->whereNull('other.ended_on')->orWhere('other.ended_on', '>', $date))
                ->where(function (QueryBuilder $identity): void {
                    $identity->whereColumn('other.user_id', 'memberships.user_id')
                        ->orWhere(fn (QueryBuilder $canonical) => $canonical
                            ->whereColumn('other.identity_key', 'memberships.identity_key')
                            ->whereColumn('other.birth_date', 'memberships.birth_date'));
                    foreach (self::REGISTRIES as $field) {
                        $identity->orWhereRaw($this->registryExpression('other.'.$field).' = '.$this->registryExpression('memberships.'.$field));
                    }
                });
        });
    }

    private function identity(array $person): array
    {
        return [
            'user_id' => $person['user_id'] ?? null,
            'fishr_number' => self::registryNumber($person['fishr_number'] ?? null),
            'rsbsa_number' => self::registryNumber($person['rsbsa_number'] ?? null),
            'identity_key' => $person['identity_key'] ?? RosterIdentity::key($person),
            'birth_date' => $person['birth_date'] ?? null,
            'name' => mb_strtolower(trim($person['first_name'] ?? '')).'|'.mb_strtolower(trim($person['last_name'] ?? '')),
        ];
    }

    private function candidates(array $identities, string $start, ?string $end = null, ?string $except = null): array
    {
        $columns = [
            'user_id' => 'user_id',
            'fishr_number' => DB::raw($this->registryExpression('fishr_number')),
            'rsbsa_number' => DB::raw($this->registryExpression('rsbsa_number')),
            'identity_key' => 'identity_key',
            'name' => DB::raw(self::NAME_EXPRESSION),
        ];
        $records = Membership::query()
            ->where(fn (Builder $query) => $query->whereNull('ended_on')->orWhere('ended_on', '>', $start))
            ->when($end !== null, fn (Builder $query) => $query->where('joined_on', '<', $end))
            ->when($except !== null, fn (Builder $query) => $query->whereKeyNot($except))
            ->where(function (Builder $query) use ($identities, $columns): void {
                foreach ($columns as $field => $column) {
                    $values = array_values(array_unique(array_filter(array_column($identities, $field), 'filled')));
                    $query->orWhereIn($column, $values);
                }
            })->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix', 'identity_key', 'birth_date',
                'user_id', ...self::REGISTRIES, 'joined_on', 'ended_on']);

        $indexed = [];
        foreach ($records as $record) {
            $identity = $this->identity($record->getAttributes());
            foreach (array_keys($columns) as $field) {
                if ($identity[$field] !== null) {
                    $indexed[$field][$identity[$field]][$record->id] = $identity;
                }
            }
        }

        return $indexed;
    }

    private function assessAgainst(array $person, array $indexed): array
    {
        $matches = [];
        foreach (['user_id', ...self::REGISTRIES, 'identity_key', 'name'] as $field) {
            $matches += $indexed[$field][$person[$field]] ?? [];
        }

        $review = [];
        foreach ($matches as $id => $match) {
            $sameBirthDate = $person['birth_date'] !== null && $person['birth_date'] === $match['birth_date'];
            $sameCanonicalIdentity = $person['identity_key'] === $match['identity_key'];
            if ($this->sameIdentifier($person, $match) || ($sameCanonicalIdentity && $sameBirthDate)) {
                return ['overlap' => true, 'review' => null];
            }
            if ($person['birth_date'] === null || $match['birth_date'] === null || $sameBirthDate) {
                $review[$id] = $match;
            }
        }

        ksort($review);

        return ['overlap' => false, 'review' => $review === [] ? null : hash('sha256', json_encode([$person, $review], JSON_THROW_ON_ERROR))];
    }

    private function sameIdentifier(array $person, array $match): bool
    {
        foreach (['user_id', ...self::REGISTRIES] as $field) {
            if ($person[$field] !== null && $person[$field] === $match[$field]) {
                return true;
            }
        }

        return false;
    }

    private function registryExpression(string $column): string
    {
        $collation = DB::getDriverName() === 'pgsql' ? ' COLLATE "C"' : '';

        return "LOWER(TRIM({$column}){$collation})";
    }
}
