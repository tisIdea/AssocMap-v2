<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE assocmap.membership_applications
                ADD COLUMN revision integer NOT NULL DEFAULT 0 CHECK (revision >= 0),
                ADD COLUMN correction_reason text,
                DROP CONSTRAINT membership_applications_status_check,
                DROP CONSTRAINT membership_application_verification_check,
                DROP CONSTRAINT membership_application_decision_check,
                ADD CONSTRAINT membership_applications_status_check CHECK (status IN ('submitted','verified','returned','approved','declined','withdrawn')),
                ADD CONSTRAINT application_return_reason CHECK ((status='returned')=(correction_reason IS NOT NULL) AND btrim(correction_reason)<>''),
                ADD CONSTRAINT membership_application_verification_check CHECK (
                    (verified_by IS NULL AND verified_at IS NULL AND status IN ('submitted','returned','declined','withdrawn'))
                    OR (verified_by IS NOT NULL AND verified_at IS NOT NULL AND status IN ('verified','approved','declined','withdrawn'))),
                ADD CONSTRAINT membership_application_decision_check CHECK (
                    (status IN ('submitted','verified','returned') AND num_nonnulls(membership_id,decided_by,decided_at,decline_reason)=0)
                    OR (status='approved' AND membership_id IS NOT NULL AND decided_by IS NOT NULL AND decided_at IS NOT NULL AND decline_reason IS NULL)
                    OR (status='declined' AND membership_id IS NULL AND decided_by IS NOT NULL AND decided_at IS NOT NULL AND decline_reason IS NOT NULL)
                    OR (status='withdrawn' AND membership_id IS NULL AND decided_by IS NULL AND decided_at IS NOT NULL AND decline_reason IS NULL));
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only. Preserve lifecycle history.');
    }
};
