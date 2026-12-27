<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION assocmap.protect_lifecycle_history() RETURNS trigger LANGUAGE plpgsql SET search_path=pg_catalog AS $$
            BEGIN
                IF TG_OP='DELETE' OR TG_TABLE_NAME='account_lifecycle_events' THEN
                    RAISE EXCEPTION 'Preserve lifecycle history' USING ERRCODE='23514';
                END IF;
                IF (to_jsonb(NEW) - ARRAY['decision','decided_by','decided_at','decision_reason','review_membership_id','reviewed_by','reviewed_at','review_note'])
                    IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['decision','decided_by','decided_at','decision_reason','review_membership_id','reviewed_by','reviewed_at','review_note'])
                    OR OLD.reviewed_at IS NOT NULL
                    OR (OLD.decision IS NOT NULL AND (OLD.review_membership_id IS NULL OR NEW.reviewed_at IS NULL
                        OR (to_jsonb(NEW) - ARRAY['reviewed_by','reviewed_at','review_note'])
                            IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['reviewed_by','reviewed_at','review_note'])))
                    OR (OLD.decision IS NULL AND (NEW.decision IS NULL OR NEW.reviewed_at IS NOT NULL)) THEN
                    RAISE EXCEPTION 'Preserve correction history' USING ERRCODE='23514';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER immutable_account_history BEFORE UPDATE OR DELETE ON assocmap.account_lifecycle_events
                FOR EACH ROW EXECUTE FUNCTION assocmap.protect_lifecycle_history();
            CREATE TRIGGER preserve_attendance_decisions BEFORE UPDATE OR DELETE ON assocmap.attendance_corrections
                FOR EACH ROW EXECUTE FUNCTION assocmap.protect_lifecycle_history();
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only. Preserve lifecycle history.');
    }
};
