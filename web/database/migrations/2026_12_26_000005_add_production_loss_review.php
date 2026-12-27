<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE assocmap.project_production_cycles
                ADD COLUMN loss_version uuid,
                ADD COLUMN loss_closed_on date,
                DROP CONSTRAINT project_cycle_loss_check,
                ADD CONSTRAINT project_cycle_loss_check CHECK (
                    (status = 'lost' AND loss_issue_id IS NOT NULL)
                    OR (status = 'completed' AND loss_issue_id IS NOT NULL AND loss_closed_on IS NOT NULL)
                    OR (status <> 'lost' AND loss_issue_id IS NULL AND loss_closed_on IS NULL)
                ),
                ADD CONSTRAINT project_loss_date_check CHECK (loss_closed_on >= started_on);

            ALTER TABLE assocmap.project_issues
                ADD COLUMN loss_state varchar(16),
                ADD COLUMN loss_note text,
                ADD COLUMN needs_reassessment boolean NOT NULL DEFAULT false;

            UPDATE assocmap.project_issues i
                SET loss_state = CASE WHEN c.status = 'growing' AND i.status = 'open'
                    THEN 'pending' ELSE 'legacy_closed' END
                FROM assocmap.project_production_cycles c
                WHERE i.category = 'production_loss' AND i.cycle_id = c.id;

            ALTER TABLE assocmap.project_issues ADD CONSTRAINT project_loss_state_check CHECK (
                (category <> 'production_loss' AND loss_state IS NULL AND loss_note IS NULL AND NOT needs_reassessment)
                OR (category = 'production_loss' AND loss_state IS NOT NULL AND
                    CASE WHEN loss_state IN ('pending', 'returned') THEN
                        status = 'open' AND (loss_state <> 'returned' OR nullif(btrim(loss_note), '') IS NOT NULL)
                    WHEN loss_state = 'legacy_closed' THEN NOT needs_reassessment
                    ELSE loss_state IN ('confirmed', 'dismissed', 'withdrawn', 'superseded')
                        AND status = 'resolved' AND resolved_by IS NOT NULL AND resolved_at IS NOT NULL
                        AND resolved_on IS NOT NULL AND nullif(btrim(resolution), '') IS NOT NULL AND NOT needs_reassessment
                    END)
            );
            CREATE UNIQUE INDEX project_issues_one_unresolved_loss ON assocmap.project_issues (cycle_id)
                WHERE loss_state IN ('pending', 'returned');
            DROP INDEX assocmap.project_issues_one_loss_per_cycle;

            -- Retain historical zero finals and their foreign keys. New harvests require actual yield.
            ALTER TABLE assocmap.project_harvests ADD CONSTRAINT project_new_harvest_positive
                CHECK (quantity > 0) NOT VALID;
            SQL);
        if (! DB::table('project_harvests')->where('quantity', 0)->exists()) {
            DB::statement('ALTER TABLE assocmap.project_harvests VALIDATE CONSTRAINT project_new_harvest_positive');
        }
    }

    public function down(): void
    {
        if (DB::table('project_production_cycles')->whereNotNull('loss_version')->exists()) {
            throw new RuntimeException('Preserve production loss review history.');
        }
        DB::unprepared(<<<'SQL'
            ALTER TABLE assocmap.project_harvests DROP CONSTRAINT project_new_harvest_positive;
            CREATE UNIQUE INDEX project_issues_one_loss_per_cycle ON assocmap.project_issues (cycle_id)
                WHERE category = 'production_loss';
            DROP INDEX assocmap.project_issues_one_unresolved_loss;
            ALTER TABLE assocmap.project_issues DROP CONSTRAINT project_loss_state_check,
                DROP COLUMN loss_state, DROP COLUMN loss_note, DROP COLUMN needs_reassessment;
            ALTER TABLE assocmap.project_production_cycles DROP CONSTRAINT project_cycle_loss_check,
                DROP COLUMN loss_version, DROP COLUMN loss_closed_on,
                ADD CONSTRAINT project_cycle_loss_check CHECK (
                    (status = 'lost' AND loss_issue_id IS NOT NULL) OR (status <> 'lost' AND loss_issue_id IS NULL)
                );
            SQL);
    }
};
