<?php

namespace Tests\ProjectPhase2A;

use App\Models\AccountRole;
use App\Models\FinanceVerificationStatus;
use App\Models\HarvestUsePurpose;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectExpense;
use App\Models\ProjectFundingSource;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectInput;
use App\Models\ProjectInputCategory;
use App\Models\ProjectInputReceipt;
use App\Models\ProjectSiteDamage;
use App\Models\ProjectStatus;
use App\Models\ProjectUnitInspection;
use App\Models\ProjectUnitStatus;
use App\Models\User;
use App\Services\Project\AuditLogger;
use App\Services\Project\Finances;
use App\Services\Project\Harvests;
use App\Services\Project\InputReceipts;
use App\Services\Project\Issues;
use App\Services\Project\ProjectStatusTransitions;
use App\Services\Project\Sites;
use App\Services\Project\Stocking;
use App\Services\Project\Units;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait ProjectPhase2DScenarios
{
    public function test_not_started_expenses_require_a_preparation_purpose_and_matching_input(): void
    {
        [$project, $saad, , $treasurer] = $this->production();
        $finances = app(Finances::class);
        $receipts = app(InputReceipts::class);
        $receive = fn (ProjectInputCategory $category) => $receipts->recordAdditional(
            $this->secretary, $project, $category->value, $category, 'kg', $this->today, 10, 'Synthetic receiver')->input;
        $feed = $receive(ProjectInputCategory::Feed);
        $installation = $receive(ProjectInputCategory::InstallationMaterial);
        $purchase = $receive(ProjectInputCategory::StockingMaterial);
        $expense = fn (User $actor, string $purpose, $input) => $finances->expense($actor, $project, $this->today, $purpose, 20, $input);

        $this->denies(fn () => $expense($treasurer, 'Routine feed', $feed), 'project status');
        $this->denies(fn () => $expense($treasurer, 'Preparation', $feed), 'project status');
        $this->denies(fn () => $expense($treasurer, 'Purchase', $feed), 'project status');
        $this->denies(fn () => $expense($treasurer, 'Routine feed', $installation), 'project status');
        $this->denies(fn () => $expense($treasurer, 'Purchase', $saad), 'association purchase');
        $this->denies(fn () => $expense($this->otherSecretary, 'Preparation', $installation));
        $this->denies(fn () => $expense($this->secretary, 'Preparation', $installation));
        $valid = $expense($treasurer, 'Preparation', $installation);
        $prestock = $expense($treasurer, 'Purchase', $purchase);
        $finances->review($this->fo, $project, $valid, true);
        $finances->review($this->fo, $project, $prestock, true);
        self::assertSame(FinanceVerificationStatus::Verified, $valid->refresh()->status);
        self::assertSame(FinanceVerificationStatus::Verified, $prestock->refresh()->status);
        $this->denies(fn () => $finances->correct($this->admin, $project, $valid, ['category' => 'Routine feed'], 'Source check'), 'project status');
        self::assertSame('Preparation', $valid->refresh()->category);

        $unusedInstallation = $this->unusedInstallationInput($project);
        $statuses = app(ProjectStatusTransitions::class);
        $statuses->suspend($this->admin, $project, 'Review', $this->today);
        $returned = $expense($treasurer, 'Routine feed', $feed);
        $pending = $expense($treasurer, 'Operating costs', $unusedInstallation);
        $finances->review($this->fo, $project, $returned, false, 'Check purpose');
        $statuses->resume($this->admin, $project, 'Resume preparation', $this->today);
        $this->denies(fn () => $finances->resubmit($treasurer, $project, $returned), 'project status');
        $this->denies(fn () => $finances->review($this->fo, $project, $pending, true), 'project status');
        $finances->correct($this->admin, $project, $pending, ['category' => 'Preparation'], 'Confirmed installation purpose');
        $finances->review($this->fo, $project, $pending, true);
        self::assertSame(FinanceVerificationStatus::Verified, $pending->refresh()->status);
    }

    public function test_damage_requires_post_clearance_inspection_without_interrupting_production(): void
    {
        [$project, $input, $first, $treasurer, $second, $site] = $this->production();
        $stocking = app(Stocking::class);
        $sites = app(Sites::class);
        $units = app(Units::class);
        $statuses = app(ProjectStatusTransitions::class);
        $inactive = $units->create($this->fo, $project, $site, 'Inactive', 'Cage');
        $units->retire($this->fo, $project, $site, $inactive, $this->today, 'Retired');
        $units->inspect($this->fo, $project, $site, $second, $this->today, 'Ready earlier today');
        $growing = $stocking->record($treasurer, $project, $first, $input, $this->today, 10, 'Before damage');
        $issue = app(Issues::class)->report($this->secretary, $project, 'site', 'Storm', $this->today, 'Damage', ['site_id' => $site]);
        $newStocking = fn () => $stocking->record($treasurer, $project, $second, $input, $this->today, 10, 'New stocking');
        $registration = fn () => $stocking->register($this->fo, $project, $second, $this->yesterday, 10, 'Previously stocked', ProjectFundingSource::Saad);

        $damage = $sites->flagDamage($this->fo, $project, $site, $issue, $this->today, 'Storm');
        self::assertSame(ProjectUnitStatus::Planned, $first->refresh()->status);
        self::assertSame(ProjectUnitStatus::Planned, $second->refresh()->status);
        self::assertSame(ProjectUnitStatus::Inactive, $inactive->refresh()->status);
        self::assertSame(ProductionCycleStatus::Growing, $growing->refresh()->status);
        $audit = ProjectAuditLog::query()->where('record_id', $second->id)->where('action', 'unit_readiness_revoked')->sole();
        self::assertSame('ready', $audit->old_values['status']);
        self::assertSame(['status' => 'planned', 'site_damage_id' => $damage->id], $audit->new_values);
        $this->denies($newStocking);
        $this->denies($registration);
        $this->denies(fn () => $units->inspect($this->fo, $project, $site, $second, $this->today, 'Still damaged'));
        $statuses->suspend($this->admin, $project, 'Storm', $this->today);
        $harvest = app(Harvests::class)->record($treasurer, $project, $growing, ProjectHarvestKind::Partial, $this->today, 4);
        $finances = app(Finances::class);
        $sale = $finances->sale($treasurer, $project, $harvest, $this->today, 1, 20);
        $finances->review($this->fo, $project, $sale, true);
        self::assertSame('20.00', $finances->summary($treasurer, $project, $growing)['gross']);

        $sites->clearDamage($this->fo, $project, $site, $this->today, 'Safe to inspect');
        self::assertSame(ProjectStatus::Suspended, $project->refresh()->workflow_status);
        self::assertSame(ProjectUnitStatus::Planned, $second->refresh()->status);
        $this->denies($newStocking, 'project status');
        $statuses->resume($this->admin, $project, 'Resume after storm', $this->today);
        $this->denies($newStocking);
        $this->denies($registration);
        // Earlier Phase 2 records could retain Ready without a post-clearance inspection.
        $second->forceFill(['status' => ProjectUnitStatus::Ready])->save();
        $this->denies($newStocking, 'fresh unit inspection');
        $this->denies($registration, 'fresh unit inspection');
        $this->denies(fn () => $units->inspect($this->formerFo, $project, $site, $second, $this->today, 'Stale assignment'));
        $this->denies(fn () => $units->inspect($this->fo, $project, $site, $second, $this->yesterday, 'Before clearance'));
        $units->inspect($this->fo, $project, $site, $second, $this->today, 'Ready after clearance today');
        self::assertSame(3, ProjectUnitInspection::query()->where('unit_id', $second->id)->count());
        $registered = $registration();
        self::assertSame($this->yesterday, $registered->started_on->toDateString());
        app(Harvests::class)->record($treasurer, $project, $registered, ProjectHarvestKind::Final, $this->today, 1);
        self::assertSame(ProductionCycleStatus::Growing, $newStocking()->status);
    }

    public function test_admin_financial_correction_reopens_review_and_preserves_attribution(): void
    {
        [$project, $input, $unit, $treasurer] = $this->production();
        $cycle = app(Stocking::class)->record($treasurer, $project, $unit, $input, $this->today, 10, 'Stock');
        $harvest = app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Partial, $this->today, 10);
        $finances = app(Finances::class);
        $sale = $finances->sale($treasurer, $project, $harvest, $this->today, 8, 10, 'First buyer');
        $finances->review($this->fo, $project, $sale, false, 'Check sale');
        foreach ([$treasurer, $this->fo] as $actor) {
            $this->denies(fn () => $finances->correct($actor, $project, $sale, ['unit_price' => 12], 'Correction'));
            $this->denies(fn () => $finances->resubmit($actor, $project, $sale, ['unit_price' => 12],
                $actor->is($this->fo) ? 'Treasurer away' : null), 'correction');
        }
        $finances->useHarvest($treasurer, $project, $harvest, $this->today, 3, HarvestUsePurpose::Retained);
        $this->denies(fn () => $finances->resubmit($treasurer, $project, $sale), 'available kilograms');
        $this->denies(fn () => $finances->correct($this->admin, $project, $sale, ['quantity_sold' => 7], ' '), 'reason');
        $this->denies(fn () => $finances->correct($this->admin, $project, $sale, ['quantity_sold' => 8, 'unit_price' => 12], 'Correct receipt'), 'available kilograms');
        $finances->correct($this->admin, $project, $sale, ['quantity_sold' => 7, 'buyer' => 'Second buyer'], 'Correct receipt');
        $sale->refresh();
        self::assertSame($treasurer->id, $sale->recorded_by);
        self::assertNull($sale->covered_role);
        self::assertNull($sale->reviewed_by);
        self::assertSame(FinanceVerificationStatus::PendingVerification, $sale->status);
        $correction = ProjectAuditLog::query()->where('record_id', $sale->id)->where('action', 'finance_corrected')->sole();
        self::assertSame($this->fo->id, $correction->old_values['reviewed_by']);
        self::assertSame('Check sale', $correction->old_values['review_reason']);
        self::assertSame('8.000', $correction->old_values['quantity_sold']);
        self::assertSame('7.000', $correction->new_values['quantity_sold']);
        self::assertTrue($correction->new_values['buyer_changed']);
        self::assertArrayNotHasKey('buyer', $correction->old_values);
        self::assertArrayNotHasKey('buyer', $correction->new_values);
        self::assertSame('admin', $correction->new_values['effective_capacity']);

        $this->denies(fn () => $finances->review($this->admin, $project, $sale, true), 'Independent');
        $treasurer->forceFill(['role' => AccountRole::Admin])->save();
        $this->denies(fn () => $finances->review($treasurer, $project, $sale, true), 'Independent');
        $finances->review($this->fo, $project, $sale, true);
        $this->denies(fn () => $finances->review($this->fo, $project, $sale, true), 'pending');
        self::assertSame('70.00', $finances->summary($this->admin, $project, $cycle)['gross']);
    }

    public function test_treasurer_handover_preserves_the_original_and_resubmitting_officer(): void
    {
        [$project, $input, $unit, $treasurer] = $this->production();
        $cycle = app(Stocking::class)->record($treasurer, $project, $unit, $input, $this->today, 10, 'Stock');
        $finances = app(Finances::class);
        $expense = $finances->expense($treasurer, $project, $this->today, 'Operating expense', 20, cycle: $cycle);
        $finances->review($this->fo, $project, $expense, false, 'Check receipt');
        DB::table('officer_terms')->where('association_id', $project->association_id)->where('position', 'treasurer')
            ->update(['starts_on' => $this->yesterday, 'ends_on' => $this->today]);
        $successor = User::factory()->create();
        $this->assignOfficer($this->association, $successor, $this->today, null, 'treasurer');
        $this->denies(fn () => $finances->resubmit($treasurer, $project, $expense), 'current officer');
        $this->denies(fn () => $finances->resubmit($this->formerFo, $project, $expense, reason: 'Officer absent'));
        $finances->resubmit($successor, $project, $expense, ['amount' => '20.00']);
        $submitted = ProjectAuditLog::query()->where('record_id', $expense->id)->where('action', 'finance_submitted')->sole();
        $resubmitted = ProjectAuditLog::query()->where('record_id', $expense->id)->where('action', 'finance_resubmitted')->sole();
        self::assertSame([$treasurer->id, 'treasurer'], [$submitted->actor_id, $submitted->new_values['effective_capacity']]);
        self::assertSame([$successor->id, 'treasurer'], [$resubmitted->actor_id, $resubmitted->new_values['effective_capacity']]);
        self::assertSame($treasurer->id, $expense->refresh()->recorded_by);
        self::assertFalse($resubmitted->new_values['material_edit']);
        $successor->forceFill(['role' => AccountRole::Admin])->save();
        $this->denies(fn () => $finances->review($successor, $project, $expense, true), 'Independent');
        $finances->review($this->fo, $project, $expense, true);
        self::assertSame(FinanceVerificationStatus::Verified, $expense->refresh()->status);
    }

    public function test_audit_insert_failure_rolls_back_finance_receipts_and_damage(): void
    {
        [$project, $input, $unit, $treasurer, , $site] = $this->production();
        $installation = $this->unusedInstallationInput($project);
        $anotherInstallation = $this->unusedInstallationInput($project);
        $finances = app(Finances::class);
        $existing = $finances->expense($treasurer, $project, $this->today, 'Preparation', 20, $installation);
        $finances->review($this->fo, $project, $existing, true);
        $issue = app(Issues::class)->report($this->secretary, $project, 'site', 'Storm', $this->today, 'Damage', ['site_id' => $site]);
        $badActor = (string) Str::uuid7();
        ProjectAuditLog::creating(function (ProjectAuditLog $log) use ($badActor) {
            if (in_array($log->action, ['finance_submitted', 'finance_corrected', 'receipt_recorded', 'unit_readiness_revoked'], true)) {
                $log->actor_id = $badActor;
            }
        });

        $auditCount = ProjectAuditLog::query()->where('project_id', $project->id)->count();
        $receiptCount = ProjectInputReceipt::query()->where('input_id', $input->id)->count();
        foreach ([
            fn () => $finances->expense($treasurer, $project, $this->today, 'Preparation', 25, $anotherInstallation),
            fn () => $finances->correct($this->admin, $project, $existing, ['amount' => 25], 'Correct amount'),
            fn () => app(InputReceipts::class)->record($this->secretary, $project, $input, $this->today, 10, 'pieces', 'Synthetic'),
            fn () => app(Sites::class)->flagDamage($this->fo, $project, $site, $issue, $this->today, 'Storm'),
        ] as $write) {
            try {
                $write();
                self::fail('Audit insertion should violate the actor foreign key.');
            } catch (QueryException $error) {
                self::assertSame('23503', $error->errorInfo[0]);
            }
        }
        self::assertSame(1, ProjectExpense::query()->where('project_id', $project->id)->count());
        self::assertSame('20.00', $existing->refresh()->amount);
        self::assertSame(FinanceVerificationStatus::Verified, $existing->status);
        self::assertSame($receiptCount, ProjectInputReceipt::query()->where('input_id', $input->id)->count());
        self::assertSame(0, ProjectSiteDamage::query()->where('site_id', $site->id)->count());
        self::assertSame(ProjectUnitStatus::Ready, $unit->refresh()->status);
        self::assertSame($auditCount, ProjectAuditLog::query()->where('project_id', $project->id)->count());
    }

    public function test_audit_requires_a_transaction_and_redacts_receipt_correction_names(): void
    {
        $project = $this->approve();
        $input = $this->input($project);
        $receipts = app(InputReceipts::class);
        $receipt = $receipts->record($this->secretary, $project, $input, $this->today, 10, 'pieces', 'Original receiver');
        $replacement = $receipts->correct($this->admin, $project, $input, $receipt, $this->today, 9, 'pieces', 'Corrected receiver', 'Receipt correction');
        $original = ProjectAuditLog::query()->where('record_id', $receipt->id)->sole();
        $corrected = ProjectAuditLog::query()->where('record_id', $replacement->id)->sole();
        self::assertSame([$this->secretary->id, 'secretary'], [$original->actor_id, $original->new_values['effective_capacity']]);
        self::assertSame([$this->admin->id, 'admin'], [$corrected->actor_id, $corrected->new_values['effective_capacity']]);
        self::assertSame('10.000', $corrected->old_values['quantity']);
        self::assertSame('9.000', $corrected->new_values['quantity']);
        self::assertTrue($corrected->new_values['receiver_changed']);
        self::assertArrayNotHasKey('receiver_name', $corrected->old_values);
        self::assertArrayNotHasKey('receiver_name', $corrected->new_values);

        $default = DB::getDefaultConnection();
        config(['database.connections.audit_without_transaction' => config("database.connections.{$default}")]);
        DB::setDefaultConnection('audit_without_transaction');
        try {
            $this->denies(fn () => app(AuditLogger::class)->write($this->admin, $project, 'no_transaction', $project, $this->today),
                'same transaction');
        } finally {
            DB::setDefaultConnection($default);
            DB::purge('audit_without_transaction');
        }
    }

    public function test_issue_links_must_share_the_same_ancestry_even_within_one_project(): void
    {
        [$project, $input, $unit, $treasurer, $otherUnit, $site] = $this->production();
        $otherSite = app(Sites::class)->placePin($this->fo, $project, $this->barangay, 'Second site', 123.96, 10.31);
        $stocking = app(Stocking::class);
        $cycle = $stocking->record($treasurer, $project, $unit, $input, $this->today, 10, 'First stock');
        $otherCycle = $stocking->record($treasurer, $project, $otherUnit, $input, $this->today, 10, 'Second stock');
        $harvests = app(Harvests::class);
        $harvest = $harvests->record($treasurer, $project, $cycle, ProjectHarvestKind::Partial, $this->today, 5);
        $otherHarvest = $harvests->record($treasurer, $project, $otherCycle, ProjectHarvestKind::Partial, $this->today, 5);
        $finances = app(Finances::class);
        $sale = $finances->sale($treasurer, $project, $harvest, $this->today, 1, 10);
        $use = $finances->useHarvest($treasurer, $project, $otherHarvest, $this->today, 1, HarvestUsePurpose::Retained);
        $expense = $finances->expense($treasurer, $project, $this->today, 'Labor', 10, cycle: $otherCycle);
        $receipt = ProjectInputReceipt::query()->where('input_id', $input->id)->sole();
        $otherInput = $this->unusedInstallationInput($project);
        $otherStockingInput = app(InputReceipts::class)->recordAdditional($this->secretary, $project, 'Other fingerlings',
            ProjectInputCategory::StockingMaterial, 'pieces', $this->today, 10, 'Synthetic receiver')->input;
        $issues = app(Issues::class);
        $report = fn (array $links) => $issues->report($this->admin, $project, 'finance', 'Check records', $this->today, 'Synthetic', $links);
        foreach ([
            ['harvest_id' => $harvest, 'unit_id' => $otherUnit],
            ['unit_id' => $unit, 'site_id' => $otherSite],
            ['sale_id' => $sale, 'site_id' => $otherSite],
            ['sale_id' => $sale, 'harvest_use_id' => $use],
            ['sale_id' => $sale, 'expense_id' => $expense],
            ['receipt_id' => $receipt, 'input_id' => $otherInput],
            ['harvest_id' => $harvest, 'input_id' => $otherStockingInput],
        ] as $links) {
            $this->denies(fn () => $report($links), 'Inconsistent issue');
        }
        $linked = $report(['sale_id' => $sale]);
        self::assertSame([$sale->id, $harvest->id, $cycle->id, $unit->id, $site->id],
            [$linked->sale_id, $linked->harvest_id, $linked->cycle_id, $linked->unit_id, $linked->site_id]);
        self::assertSame($input->id, $report(['cycle_id' => $cycle, 'receipt_id' => $receipt])->input_id);
        self::assertSame($otherInput->id, $report(['cycle_id' => $cycle, 'input_id' => $otherInput])->input_id);
        $member = User::factory()->create();
        DB::table('memberships')->insert([
            'id' => (string) Str::uuid7(), 'association_id' => $project->association_id, 'user_id' => $member->id,
            'first_name' => 'Synthetic', 'last_name' => 'Member', 'joined_on' => $this->today,
        ]);
        $memberIssue = $issues->report($member, $project, 'harvest', 'Harvest concern', $this->today, 'Synthetic', ['harvest_id' => $harvest]);
        self::assertSame($member->id, $memberIssue->recorded_by);
        self::assertSame($unit->id, $memberIssue->unit_id);
        $this->denies(fn () => $issues->report($member, $project, 'finance', 'Finance concern', $this->today, 'Synthetic', ['sale_id' => $sale]));
    }

    private function unusedInstallationInput(Project $project): ProjectInput
    {
        return app(InputReceipts::class)->recordAdditional($this->secretary, $project, 'Installation material',
            ProjectInputCategory::InstallationMaterial, 'kg', $this->today, 10, 'Synthetic receiver')->input;
    }
}
