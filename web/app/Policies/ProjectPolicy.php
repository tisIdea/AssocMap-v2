<?php

namespace App\Policies;

use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->exists && $user->status === AccountStatus::Active
            && ($user->recognizedRole() === AccountRole::Admin || Association::query()->visibleTo($user)->exists());
    }

    public function view(User $user, Project $project): bool
    {
        return $this->withinScope($user, $project);
    }

    public function create(User $user, Association $association): bool
    {
        return $association->exists && $this->isStaff($user)
            && Association::query()->visibleTo($user)->whereKey($association->getRawOriginal('id'))->exists();
    }

    public function reviewApprovals(User $user): bool
    {
        return $user->exists && $user->status === AccountStatus::Active && $this->isStaff($user);
    }

    public function manualApprovalReview(User $user): bool
    {
        return $this->reviewApprovals($user) && $user->recognizedRole() === AccountRole::Admin;
    }

    public function downloadApprovalSource(User $user): bool
    {
        // Project visibility cannot prove authorization for a PDF's full contents.
        return $this->manualApprovalReview($user);
    }

    public function importApproval(User $user, Project $project): bool
    {
        return $this->isStaff($user) && $this->withinScope($user, $project);
    }

    public function voidApproval(User $user, Project $project): bool
    {
        return $user->recognizedRole() === AccountRole::Admin && $this->withinScope($user, $project);
    }

    public function manageSite(User $user, Project $project): bool
    {
        return $this->isStaff($user) && $this->withinScope($user, $project);
    }

    public function publishSite(User $user, Project $project): bool
    {
        return $this->manageSite($user, $project);
    }

    public function withdrawSite(User $user, Project $project): bool
    {
        return $this->manageSite($user, $project);
    }

    public function managePhotos(User $user, Project $project): bool
    {
        return $this->manageSite($user, $project) && ! $project->archived_at
            && Project::query()->whereKey($project)->withLiveApproval()->whereHas('association', fn ($query) => $query->whereNull('archived_at'))->exists();
    }

    public function inspectUnit(User $user, Project $project): bool
    {
        return $user->recognizedRole() === AccountRole::FieldOfficer && $this->withinScope($user, $project);
    }

    public function registerExistingCycle(User $user, Project $project): bool
    {
        return $this->isStaff($user) && $this->withinScope($user, $project);
    }

    public function adjustCycle(User $user, Project $project): bool
    {
        return $user->recognizedRole() === AccountRole::FieldOfficer && $this->withinScope($user, $project);
    }

    public function recordInput(User $user, Project $project): bool
    {
        return $this->withinScope($user, $project, AssociationPosition::Secretary);
    }

    public function reviewExcess(User $user, Project $project): bool
    {
        return $user->recognizedRole() === AccountRole::FieldOfficer && $this->withinScope($user, $project);
    }

    public function reviseInventory(User $user, Project $project): bool
    {
        return $user->recognizedRole() === AccountRole::AssociationMember && $this->recordInput($user, $project);
    }

    public function viewInputInventory(User $user, Project $project): bool
    {
        return $this->view($user, $project);
    }

    public function verifySiteReadiness(User $user, Project $project): bool
    {
        return $user->recognizedRole() === AccountRole::FieldOfficer && $this->withinScope($user, $project);
    }

    public function viewInstallationReasons(User $user, Project $project): bool
    {
        return $this->withinScope($user, $project, AssociationPosition::Secretary);
    }

    public function recordStocking(User $user, Project $project): bool
    {
        return $this->withinScope($user, $project, AssociationPosition::Treasurer);
    }

    // Directory labels only. Each site query also checks current association scope.
    public function viewSiteStatus(User $user): bool
    {
        return $this->isStaff($user) && $this->viewAny($user);
    }

    public function monitorProduction(User $user, Project $project): bool
    {
        return in_array($user->recognizedRole(), [AccountRole::FieldOfficer, AccountRole::AssociationMember], true)
            && $this->recordStocking($user, $project);
    }

    public function recordHarvest(User $user, Project $project): bool
    {
        return $this->withinScope($user, $project, AssociationPosition::Treasurer);
    }

    public function recordFinance(User $user, Project $project): bool
    {
        return $this->withinScope($user, $project, AssociationPosition::Treasurer);
    }

    public function reviewFinance(User $user, Project $project): bool
    {
        return $this->isStaff($user) && $this->withinScope($user, $project);
    }

    public function decideFinance(User $user, Project $project): bool
    {
        return $user->recognizedRole() === AccountRole::FieldOfficer && $this->withinScope($user, $project);
    }

    public function reportLoss(User $user, Project $project): bool
    {
        return $user->recognizedRole() === AccountRole::AssociationMember && $this->withinScope($user, $project);
    }

    public function reviewLoss(User $user, Project $project): bool
    {
        return $user->recognizedRole() === AccountRole::FieldOfficer && $this->withinScope($user, $project);
    }

    public function reportIssue(User $user, Project $project): bool
    {
        return $this->withinScope($user, $project);
    }

    public function assessIssue(User $user, Project $project): bool
    {
        return $user->recognizedRole() === AccountRole::FieldOfficer && $this->withinScope($user, $project);
    }

    public function correctEntry(User $user, Project $project): bool
    {
        return $user->recognizedRole() === AccountRole::Admin && $this->withinScope($user, $project);
    }

    public function requestStatus(User $user, Project $project): bool
    {
        return $user->recognizedRole() === AccountRole::FieldOfficer && $this->withinScope($user, $project);
    }

    public function transitionStatus(User $user, Project $project): bool
    {
        return $user->recognizedRole() === AccountRole::Admin && $this->withinScope($user, $project);
    }

    public function viewAuditHistory(User $user, Project $project): bool
    {
        return $this->transitionStatus($user, $project);
    }

    public function recordVisit(User $user, Project $project): bool
    {
        return $user->recognizedRole() === AccountRole::FieldOfficer && $this->viewVisitReports($user, $project);
    }

    public function manageTraining(User $user, Project $project): bool
    {
        return $this->isStaff($user) && $project->archived_at === null
            && $project->association?->archived_at === null && $this->withinScope($user, $project);
    }

    public function viewVisitReports(User $user, Project $project): bool
    {
        return $this->withinScope($user, $project) && $project->archived_at === null
            && $project->association?->archived_at === null;
    }

    private function isStaff(User $user): bool
    {
        return in_array($user->recognizedRole(), [AccountRole::Admin, AccountRole::FieldOfficer], true);
    }

    // Phase 2 services enforce workflow status, balances, stocking and fallback eligibility on save.
    private function withinScope(User $user, Project $project, ?AssociationPosition $position = null): bool
    {
        return $project->exists
            && Project::query()->visibleTo($user, $position)->whereKey($project->getRawOriginal('id'))->exists();
    }
}
