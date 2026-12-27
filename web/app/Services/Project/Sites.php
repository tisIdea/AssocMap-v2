<?php

namespace App\Services\Project;

use App\Models\AssociationPosition;
use App\Models\Barangay;
use App\Models\Project;
use App\Models\ProjectInstallation;
use App\Models\ProjectIssue;
use App\Models\ProjectSite;
use App\Models\ProjectSiteDamage;
use App\Models\ProjectUnitStatus;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class Sites
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private FallbackContext $fallback, private AuditLogger $audit) {}

    public function placePin(User $actor, Project $project, Barangay|int $barangay, string $name, float $longitude, float $latitude,
        ?string $operationKey = null): ProjectSite
    {
        return SiteOperation::write(function () use ($actor, $project, $barangay, $name, $longitude, $latitude, $operationKey): ProjectSite {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            $this->authorize($actor, 'manageSite', $project);
            $this->ensureCoordinates($longitude, $latitude);
            $barangayId = $barangay instanceof Barangay ? (int) $barangay->getRawOriginal('id') : $barangay;
            $name = $this->text($name, 'site name', 150);
            // Hash the exact double-precision coordinates independently of PHP's JSON precision setting.
            $operation = $operationKey === null ? null : new SiteOperation($operationKey, [
                $barangayId, $name, bin2hex(pack('E2', $longitude, $latitude)),
            ]);
            if ($operation !== null) {
                $previous = $project->sites()->where('recorded_by', $actor->id)->where('operation_key', $operation->key)->first();
                if ($previous !== null) {
                    if ($previous->archived_at !== null) {
                        throw new DomainRuleException('This site is unavailable.');
                    }
                    $operation->ensureMatches($previous->request_fingerprint);

                    return $previous;
                }
            }

            $this->ensureApproved($project);
            $this->status->ensure($actor, $project, 'site');
            $barangay = Barangay::query()->whereHas('municipality', fn ($query) => $query->inCebu())
                ->find($barangayId) ?? throw new DomainRuleException('Select a Cebu barangay.', field: 'barangay_id');
            $site = (new ProjectSite)->forceFill([
                'project_id' => $project->id, 'barangay_id' => $barangay->id,
                'name' => $name,
                'longitude' => $longitude, 'latitude' => $latitude,
            ] + ($operation === null ? [] : $operation->metadata() + ['recorded_by' => $actor->id]));
            if (! $site->save()) {
                throw new DomainRuleException('The site pin could not be saved.');
            }
            $this->audit->write($actor, $project, 'site_pin_placed', $site, now('Asia/Manila')->toDateString(),
                new: $site->only(['longitude', 'latitude', 'barangay_id']));

            return $site;
        }, $operationKey === null ? null : 'project_sites_operation_unique');
    }

    private function ensureCoordinates(float $longitude, float $latitude): void
    {
        if (! is_finite($longitude) || ! is_finite($latitude) || $longitude < 123.30 || $longitude > 124.67
            || $latitude < 9.41 || $latitude > 11.35) {
            throw new DomainRuleException('Place the actual site pin within Cebu bounds.');
        }
    }

    private function ensureApproved(Project $project): void
    {
        if (! Project::query()->withLiveApproval()->whereKey($project->id)->exists()) {
            throw new DomainRuleException('This project requires a live approval.');
        }
    }

    public function dependencies(string $siteId): array
    {
        $dependencies = [];
        foreach (['project_installations' => 'installations', 'project_units' => 'units and their inspection or production history',
            'project_site_damage' => 'damage reports', 'project_issues' => 'issues'] as $table => $label) {
            if (DB::table($table)->where('site_id', $siteId)->exists()) {
                $dependencies[] = $label;
            }
        }

        return $dependencies;
    }

    public function changePrivateSite(User $actor, Project $project, ProjectSite $site, ?array $correction): void
    {
        DB::transaction(function () use ($actor, $project, $site, $correction): void {
            [$actor, $project] = $this->scoped($actor, $project, 'manageSite');
            $this->ensureApproved($project);
            $this->status->ensure($actor, $project, 'site');
            $site = $this->site($project, $site);
            if ($site->published_at !== null) {
                throw new DomainRuleException('Unpublish the site first.');
            }
            $old = $site->only(['name', 'barangay_id', 'longitude', 'latitude', 'verified_on', 'verified_by', 'archived_at']);
            $site->forceFill(['verified_on' => null, 'verified_by' => null]);
            if ($correction === null) {
                $dependencies = $this->dependencies($site->id);
                if ($dependencies) {
                    throw new DomainRuleException('This site cannot be archived because it has '.implode(', ', $dependencies).'.');
                }
                $this->stamp($site, 'archived_at');
            } else {
                $this->correct($site, $correction);
                if (! $site->isDirty()) {
                    return;
                }
            }
            if (! $site->save()) {
                throw new DomainRuleException('The site change could not be saved.');
            }
            $this->audit->write($actor, $project, $correction === null ? 'site_archived' : 'site_corrected',
                $site, now('Asia/Manila')->toDateString(), old: $old, new: $site->only(array_keys($old)));
        });
    }

    private function correct(ProjectSite $site, array $data): void
    {
        if (filter_var($data['same_site'] ?? false, FILTER_VALIDATE_BOOLEAN) !== true) {
            throw new DomainRuleException('Confirm that this is the same physical site.', field: 'same_site');
        }
        if (isset($data['previous_latitude'], $data['previous_longitude'])
            && ((float) $site->latitude !== (float) $data['previous_latitude'] || (float) $site->longitude !== (float) $data['previous_longitude'])) {
            throw new DomainRuleException('The saved location changed. Review the current pin before confirming again.');
        }
        $this->ensureCoordinates((float) $data['longitude'], (float) $data['latitude']);
        $barangay = Barangay::query()->whereHas('municipality', fn ($query) => $query->inCebu())
            ->find($data['barangay_id']) ?? throw new DomainRuleException('Select a Cebu barangay.', field: 'barangay_id');
        $site->forceFill([
            'name' => $this->text($data['name'], 'site name', 150),
            'barangay_id' => $barangay->id, 'longitude' => (float) $data['longitude'], 'latitude' => (float) $data['latitude'],
        ]);
    }

    public function publish(User $actor, Project $project, ProjectSite $site, string $checkedOn): void
    {
        DB::transaction(function () use ($actor, $project, $site, $checkedOn): void {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            $this->authorize($actor, 'publishSite', $project);
            $this->status->ensure($actor, $project, 'site');
            $site = $this->site($project, $site);
            $checkedOn = $this->date($checkedOn);
            if ($site->published_at !== null || ! Project::query()->withLiveApproval()->whereKey($project->id)->exists()) {
                throw new DomainRuleException('Only an unpublished pin on an approved project can be published.');
            }

            $site->forceFill([
                'verified_by' => $actor->id, 'verified_on' => $checkedOn,
                'published_by' => $actor->id,
            ]);
            $this->stamp($site, 'published_at');
            $site->save();
            $this->audit->write($actor, $project, 'site_published', $site, $checkedOn, old: ['published' => false],
                new: ['published' => true, 'verified_by' => $actor->id]);
        });
    }

    public function withdraw(User $actor, Project $project, ProjectSite $site, ?string $reason = null): void
    {
        DB::transaction(function () use ($actor, $project, $site, $reason): void {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            // Staff can still remove publication after the last approval has been voided.
            $this->authorize($actor, 'withdrawSite', $project);
            $this->status->ensure($actor, $project, 'withdraw_site');
            $site = $this->site($project, $site);
            if ($site->published_at === null) {
                throw new DomainRuleException('This site pin is already private.');
            }
            if (! $project->acceptsMonitoring()) {
                $reason = $this->text($reason, 'privacy or safety reason');
            }
            $old = $site->only(['published_at', 'published_by', 'verified_on', 'verified_by']);
            $site->forceFill(['published_by' => null, 'published_at' => null, 'verified_by' => null, 'verified_on' => null])->save();
            $this->audit->write($actor, $project, 'site_withdrawn', $site, now('Asia/Manila')->toDateString(),
                reason: $reason, old: ['published' => true] + $old, new: ['published' => false]);
        });
    }

    public function recordInstallation(User $actor, Project $project, ProjectSite $site, string $eventOn,
        bool $complete, ?string $fallbackReason = null, ?string $foUnavailableReason = null): ProjectInstallation
    {
        return DB::transaction(function () use ($actor, $project, $site, $eventOn, $complete, $fallbackReason, $foUnavailableReason): ProjectInstallation {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            $this->authorize($actor, 'recordInstallation', $project);
            $context = $this->fallback->forRecording($actor, $project, AssociationPosition::Secretary, $eventOn, $fallbackReason, $foUnavailableReason);
            $this->status->ensure($actor, $project, 'installation');
            $site = $this->site($project, $site);

            return $this->saveInstallation($actor, $project, $site, $context, $complete);
        });
    }

    public function flagDamage(User $actor, Project $project, ProjectSite $site, ProjectIssue $issue, string $incidentOn, string $findings): ProjectSiteDamage
    {
        return DB::transaction(function () use ($actor, $project, $site, $issue, $incidentOn, $findings): ProjectSiteDamage {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            $this->authorize($actor, 'manageSite', $project);
            $this->status->ensure($actor, $project, 'unit_or_damage');
            $site = $this->site($project, $site);
            $incidentOn = $this->date($incidentOn);

            $issue = ProjectIssue::query()->where('project_id', $project->id)->where('site_id', $site->id)
                ->where('category', '<>', 'production_loss')
                ->lockForUpdate()->find($this->recordId($issue));
            if ($issue === null || $issue->incident_on->toDateString() !== $incidentOn || ProjectSiteDamage::query()->where('issue_id', $issue->id)->exists()) {
                throw new DomainRuleException('Select an unused issue for this site and incident date.');
            }
            if ($this->openDamage($site)->exists()) {
                throw new DomainRuleException('This site already has an open damage flag.');
            }

            $damage = new ProjectSiteDamage;
            $damage->forceFill([
                'project_id' => $project->id, 'site_id' => $site->id, 'issue_id' => $issue->id,
                'recorded_by' => $actor->id, 'incident_on' => $incidentOn,
                'findings' => $this->text($findings, 'damage findings'),
            ])->save();
            $this->audit->write($actor, $project, 'site_damage_flagged', $damage, $incidentOn,
                new: $damage->only(['site_id', 'issue_id', 'findings']));

            $ready = $site->units()->where('status', ProjectUnitStatus::Ready)->orderBy('id')->lockForUpdate()->get();
            foreach ($ready as $unit) {
                $unit->forceFill(['status' => ProjectUnitStatus::Planned])->save();
                $this->audit->write($actor, $project, 'unit_readiness_revoked', $unit, $incidentOn,
                    old: ['status' => ProjectUnitStatus::Ready->value],
                    new: ['status' => ProjectUnitStatus::Planned->value, 'site_damage_id' => $damage->id]);
            }

            return $damage;
        });
    }

    public function clearDamage(User $actor, Project $project, ProjectSite $site, string $inspectedOn, string $findings,
        ?string $damageId = null): void
    {
        DB::transaction(function () use ($actor, $project, $site, $inspectedOn, $findings, $damageId): void {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            $this->authorize($actor, 'manageSite', $project);
            $this->status->ensure($actor, $project, 'unit_or_damage');
            $site = $this->site($project, $site);

            $inspectedOn = $this->date($inspectedOn);
            $damage = $this->openDamage($site)->lockForUpdate()->first();
            if ($damage === null || ($damageId !== null && $damageId !== $damage->id) || $inspectedOn < $damage->incident_on->toDateString()) {
                throw new DomainRuleException('Record a satisfactory inspection on or after the damage incident.');
            }
            $findings = $this->text($findings, 'clearance inspection findings');
            $damage->forceFill(['cleared_by' => $actor->id, 'clearance_findings' => $findings]);
            $this->stamp($damage, 'cleared_at');
            $damage->save();
            $this->audit->write($actor, $project, 'site_damage_cleared', $damage, $inspectedOn,
                old: ['cleared' => false], new: ['cleared' => true, 'findings' => $findings]);
        });
    }

    private function saveInstallation(User $actor, Project $project, ProjectSite $site, array $context, bool $complete): ProjectInstallation
    {
        $eventOn = $context['event_on'];
        $start = ProjectInstallation::query()->where('site_id', $site->id)->whereNull('completed_on')->value('started_on')?->toDateString();
        $finished = ProjectInstallation::query()->where('site_id', $site->id)->whereNotNull('completed_on')->exists();
        if ($finished || ($complete && ($start === null || $eventOn < $start)) || (! $complete && $start !== null)) {
            throw new DomainRuleException('Installation can start once and completion must follow its recorded start.');
        }

        $installation = new ProjectInstallation;
        $installation->forceFill($context + [
            'project_id' => $project->id, 'site_id' => $site->id,
            'started_on' => $start ?? $eventOn, 'completed_on' => $complete ? $eventOn : null,
        ])->save();
        if (! $complete && ($project->actual_start_date === null || $eventOn < $project->actual_start_date->toDateString())) {
            $project->actual_start_date = $eventOn;
            $project->save();
        }
        $this->audit->write($actor, $project, $complete ? 'installation_completed' : 'installation_started',
            $installation, $eventOn, $context['fallback_reason'],
            new: Arr::only($installation->attributesToArray(), ['started_on', 'completed_on', 'covered_role']),
            capacity: AssociationPosition::Secretary);

        return $installation;
    }
}
