<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE assocmap.attendance_corrections (
                id uuid PRIMARY KEY,
                association_id uuid NOT NULL,
                application_id uuid NOT NULL,
                meeting_id uuid NOT NULL,
                FOREIGN KEY (association_id,meeting_id) REFERENCES assocmap.association_meetings(association_id,id) ON DELETE RESTRICT,
                FOREIGN KEY (association_id,application_id) REFERENCES assocmap.membership_applications(association_id,id) ON DELETE RESTRICT,
                previous_present boolean NOT NULL,
                proposed_present boolean NOT NULL CHECK (proposed_present <> previous_present),
                requested_by uuid NOT NULL REFERENCES assocmap.users ON DELETE RESTRICT,
                requested_at timestamptz NOT NULL DEFAULT clock_timestamp(),
                reason varchar(500) NOT NULL CHECK (btrim(reason)<>''),
                substitute boolean NOT NULL,
                decision varchar(12) CHECK (decision IN ('approved','declined')),
                decided_by uuid REFERENCES assocmap.users ON DELETE RESTRICT,
                decided_at timestamptz,
                decision_reason varchar(500) CHECK (btrim(decision_reason)<>''),
                review_membership_id uuid REFERENCES assocmap.memberships ON DELETE RESTRICT,
                reviewed_by uuid REFERENCES assocmap.users ON DELETE RESTRICT,
                reviewed_at timestamptz,
                review_note varchar(500) CHECK (btrim(review_note)<>''),
                CHECK (num_nonnulls(decision,decided_by,decided_at,decision_reason) IN (0,4)),
                CHECK (requested_by <> decided_by),
                CHECK (review_membership_id IS NULL OR decision IS NOT DISTINCT FROM 'approved'),
                CHECK (num_nonnulls(reviewed_by,reviewed_at,review_note)=0 OR
                    (review_membership_id IS NOT NULL AND num_nonnulls(reviewed_by,reviewed_at,review_note)=3))
            );
            CREATE UNIQUE INDEX pending_attendance_request ON assocmap.attendance_corrections(meeting_id,application_id) WHERE decision IS NULL;
            CREATE INDEX attendance_history ON assocmap.attendance_corrections(application_id,meeting_id,decided_at DESC);
            CREATE INDEX attendance_inbox ON assocmap.attendance_corrections(association_id,requested_at DESC);
            CREATE INDEX attendance_requester ON assocmap.attendance_corrections(requested_by);
            CREATE INDEX attendance_decider ON assocmap.attendance_corrections(decided_by);
            CREATE INDEX attendance_review_member ON assocmap.attendance_corrections(review_membership_id);
            CREATE INDEX attendance_reviewer ON assocmap.attendance_corrections(reviewed_by);
            ALTER TABLE assocmap.attendance_corrections ENABLE ROW LEVEL SECURITY;
            REVOKE ALL ON assocmap.attendance_corrections FROM PUBLIC;
            DO $$ BEGIN
                IF EXISTS (SELECT FROM pg_roles WHERE rolname='assocmap_web') THEN
                    GRANT SELECT, INSERT, UPDATE(decision,decided_by,decided_at,decision_reason,review_membership_id,reviewed_by,reviewed_at,review_note)
                        ON assocmap.attendance_corrections TO assocmap_web;
                    CREATE POLICY am_web_select ON assocmap.attendance_corrections FOR SELECT TO assocmap_web USING (true);
                    CREATE POLICY am_web_insert ON assocmap.attendance_corrections FOR INSERT TO assocmap_web WITH CHECK (decision IS NULL);
                    CREATE POLICY am_web_update ON assocmap.attendance_corrections FOR UPDATE TO assocmap_web USING (decision IS NULL OR (review_membership_id IS NOT NULL AND reviewed_at IS NULL));
                END IF;
            END $$;
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only. Preserve lifecycle history.');
    }
};
