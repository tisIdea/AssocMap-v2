<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE assocmap.account_lifecycle_events (
                id uuid PRIMARY KEY,
                actor_id uuid REFERENCES assocmap.users ON DELETE RESTRICT,
                user_id uuid REFERENCES assocmap.users ON DELETE RESTRICT,
                application_id uuid REFERENCES assocmap.membership_applications ON DELETE RESTRICT,
                membership_id uuid REFERENCES assocmap.memberships ON DELETE RESTRICT,
                action varchar(80) NOT NULL,
                outcome varchar(40) NOT NULL,
                reason text,
                changes jsonb NOT NULL,
                created_at timestamptz NOT NULL DEFAULT clock_timestamp()
            );
            CREATE INDEX lifecycle_actor ON assocmap.account_lifecycle_events(actor_id);
            CREATE INDEX lifecycle_account ON assocmap.account_lifecycle_events(user_id, created_at);
            CREATE INDEX lifecycle_application ON assocmap.account_lifecycle_events(application_id);
            CREATE INDEX lifecycle_member ON assocmap.account_lifecycle_events(membership_id);
            ALTER TABLE assocmap.account_lifecycle_events ENABLE ROW LEVEL SECURITY;
            REVOKE ALL ON assocmap.account_lifecycle_events FROM PUBLIC;
            DO $$ BEGIN
                IF EXISTS (SELECT FROM pg_roles WHERE rolname='assocmap_web') THEN
                    GRANT INSERT ON assocmap.account_lifecycle_events TO assocmap_web;
                    CREATE POLICY am_web_insert ON assocmap.account_lifecycle_events FOR INSERT TO assocmap_web WITH CHECK (true);
                END IF;
            END $$;
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only. Preserve lifecycle history.');
    }
};
