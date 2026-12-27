<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE assocmap.users ADD COLUMN verified_recovery_phone text,
                ADD COLUMN recovery_request text, ADD COLUMN recovery_hash varchar(64) UNIQUE;
            ALTER TABLE assocmap.field_officer_invitations ADD COLUMN revision integer NOT NULL DEFAULT 0 CHECK (revision>=0);
            ALTER TABLE assocmap.memberships ADD COLUMN activation_revision integer NOT NULL DEFAULT 0 CHECK (activation_revision>=0);
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only. Preserve lifecycle history.');
    }
};
