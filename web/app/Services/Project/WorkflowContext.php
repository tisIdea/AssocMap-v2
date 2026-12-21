<?php

namespace App\Services\Project;

use App\Models\AccountStatus;
use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectProductionDefault;
use App\Models\ProjectSite;
use App\Models\ProjectSiteDamage;
use App\Models\User;
use Brick\Math\BigDecimal;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

trait WorkflowContext
{
    private function scoped(User $actor, Project $project, string $ability = 'view'): array
    {
        $actor = $this->actor($actor);
        $project = $this->project($project);
        $this->authorize($actor, $ability, $project);

        return [$actor, $project];
    }

    private function treasurer(User $actor, Project $project, string $date, ?string $reason, ?string $foUnavailableReason): array
    {
        $context = $this->fallback->forRecording($actor, $project, AssociationPosition::Treasurer, $date, $reason, $foUnavailableReason);
        unset($context['event_on']);

        return $context;
    }

    private function lockedCycle(Project $project, ProjectProductionCycle $cycle): ProjectProductionCycle
    {
        return $project->cycles()->where('status', '<>', ProductionCycleStatus::Voided->value)
            ->lockForUpdate()->find($this->recordId($cycle)) ?? throw new DomainRuleException('Cycle unavailable.');
    }

    private function plan(Project $project): Builder
    {
        return ProjectProductionDefault::query()
            ->where('commodity_id', $project->commodity_id)
            ->whereRaw('lower(production_system) = ?', [mb_strtolower($project->production_system)]);
    }

    private function seaweed(Project $project): bool
    {
        return mb_strtolower($project->commodity->name) === 'seaweed';
    }

    private function money(mixed $amount): string
    {
        if ((! is_int($amount) && ! is_string($amount)) || ! preg_match('/\A\d{1,14}(?:\.\d{1,2})?\z/', (string) $amount) || ! BigDecimal::of($amount)->isPositive()) {
            throw new DomainRuleException('Enter a positive amount with at most two decimal places.');
        }

        return (string) BigDecimal::of($amount)->toScale(2);
    }

    private function actor(User $actor): User
    {
        // HTTP callers must supply the authenticated account. This only refreshes its persisted authority.
        $current = User::query()->sharedLock()->find($this->recordId($actor));
        if ($current?->status !== AccountStatus::Active || $current->recognizedRole() === null) {
            throw new DomainRuleException('You cannot perform this action.');
        }

        return $current;
    }

    private function association(string $id): Association
    {
        return Association::query()->whereNull('archived_at')->lockForUpdate()->find($id)
            ?? throw new DomainRuleException('This association is unavailable.');
    }

    private function project(Project $project): Project
    {
        $id = $this->recordId($project);
        $parent = Project::query()->whereNull('archived_at')->whereKey($id)->value('association_id');
        if ($parent === null) {
            throw new DomainRuleException('This project is unavailable.');
        }

        // Assignment changes lock the association. Project writes lock its workflow before any child rows.
        $this->association($parent);

        return Project::query()->whereNull('archived_at')->where('association_id', $parent)->lockForUpdate()->find($id)
            ?? throw new DomainRuleException('This project is unavailable.');
    }

    private function authorize(User $actor, string $ability, Model $record): void
    {
        $arguments = $record instanceof Association ? [Project::class, $record] : $record;
        if (Gate::forUser($actor)->denies($ability, $arguments)) {
            throw new DomainRuleException('You cannot perform this action for this project.');
        }
    }

    private function site(Project $project, ProjectSite $site): ProjectSite
    {
        return $project->sites()->whereNull('archived_at')->lockForUpdate()->find($this->recordId($site))
            ?? throw new DomainRuleException('This site is unavailable.');
    }

    private function openDamage(ProjectSite $site): Builder
    {
        return ProjectSiteDamage::query()->where('site_id', $site->id)->whereNull('cleared_at');
    }

    private function siteClearanceDate(ProjectSite $site): ?string
    {
        $damage = ProjectSiteDamage::query()->where('site_id', $site->id)->whereNotNull('cleared_at');
        $inspection = ProjectAuditLog::query()->where('project_id', $site->project_id)
            ->where('action', 'site_damage_cleared')->where('record_type', (new ProjectSiteDamage)->getTable())
            ->whereIn('record_id', (clone $damage)->select('id'))->max('effective_on');

        return max($inspection, $damage->max('incident_on'));
    }

    private function stamp(Model $record, string $column): void
    {
        // Preserve the offset when PostgreSQL interprets a timestamp in the connection time zone.
        $record->setRawAttributes(array_replace($record->getAttributes(), [
            $column => now('UTC')->format('Y-m-d H:i:sP'),
        ]));
    }

    private function recordId(Model $record): string
    {
        $id = $record->getRawOriginal($record->getKeyName());
        if (! $record->exists || ! is_string($id) || ! Str::isUuid($id)) {
            throw new DomainRuleException('The selected record is unavailable.');
        }

        return $id;
    }

    private function date(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $value)) {
            throw new DomainRuleException('Enter a valid date no later than today.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Manila'));
        if ($date === false || $date->format('Y-m-d') !== $value || str_starts_with($value, '0000-') || $value > now('Asia/Manila')->toDateString()) {
            throw new DomainRuleException('Enter a valid date no later than today.');
        }

        return $value;
    }

    private function text(mixed $value, string $label, int $max = 2000): string
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
            throw new DomainRuleException("Enter a valid {$label}.");
        }
        $value = Str::squish($value);
        if ($value === '' || mb_strlen($value) > $max || str_contains($value, "\0")) {
            throw new DomainRuleException("Enter a valid {$label}.");
        }

        return $value;
    }

    private function quantity(mixed $value, bool $allowZero = false): string
    {
        if ((! is_int($value) && ! is_string($value)) || ! preg_match('/\A[0-9]{1,13}(?:\.[0-9]{1,3})?\z/', (string) $value)) {
            throw new DomainRuleException('Enter a quantity with at most three decimal places.');
        }
        $quantity = BigDecimal::of($value)->toScale(3);
        if ($quantity->isZero() && ! $allowZero) {
            throw new DomainRuleException('Enter a quantity greater than zero.');
        }

        return (string) $quantity;
    }
}
