<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->enforcePeriods();
        }

        Schema::table('membership_applications', function (Blueprint $table): void {
            $table->string('distinct_identity_review', 64)->nullable();
        });
    }

    private function enforcePeriods(): void
    {
        $extensionSchema = DB::table('pg_catalog.pg_extension as extension')
            ->join('pg_catalog.pg_namespace as namespace', 'namespace.oid', '=', 'extension.extnamespace')
            ->where('extension.extname', 'btree_gist')->value('namespace.nspname');
        if (! is_string($extensionSchema)) {
            throw new RuntimeException('The existing btree_gist extension is required.');
        }
        DB::select("SELECT pg_catalog.set_config('search_path', pg_catalog.current_setting('search_path') || ', ' || pg_catalog.quote_ident(?), true)", [$extensionSchema]);
        DB::statement('SET LOCAL row_security = off');
        DB::statement('LOCK TABLE assocmap.memberships IN ACCESS EXCLUSIVE MODE');

        $hasConflicts = DB::selectOne(<<<'SQL'
            SELECT EXISTS (
                SELECT 1 FROM assocmap.memberships WHERE birth_date IS NOT NULL AND identity_key IS NULL
            ) OR EXISTS (
                SELECT 1
                FROM assocmap.memberships a
                JOIN assocmap.memberships b ON a.id < b.id
                    AND daterange(a.joined_on, a.ended_on, '[)') && daterange(b.joined_on, b.ended_on, '[)')
                    AND (
                        a.user_id = b.user_id
                        OR (a.identity_key = b.identity_key AND a.birth_date = b.birth_date)
                        OR lower(trim(a.fishr_number) COLLATE "C") = lower(trim(b.fishr_number) COLLATE "C")
                        OR lower(trim(a.rsbsa_number) COLLATE "C") = lower(trim(b.rsbsa_number) COLLATE "C")
                    )
            ) AS found
            SQL)->found;
        if ($hasConflicts) {
            throw new RuntimeException('Roster conflicts must be reviewed before applying this migration. Run the read-only membership conflict audit.');
        }

        DB::unprepared(<<<'SQL'
            ALTER TABLE assocmap.memberships
                ADD CONSTRAINT memberships_identity_overlap_user EXCLUDE USING gist
                    (user_id WITH =, daterange(joined_on, ended_on, '[)') WITH &&) WHERE (user_id IS NOT NULL),
                ADD CONSTRAINT memberships_identity_overlap_fishr EXCLUDE USING gist
                    ((lower(trim(fishr_number) COLLATE "C")) WITH =, daterange(joined_on, ended_on, '[)') WITH &&)
                    WHERE (fishr_number IS NOT NULL),
                ADD CONSTRAINT memberships_identity_overlap_rsbsa EXCLUDE USING gist
                    ((lower(trim(rsbsa_number) COLLATE "C")) WITH =, daterange(joined_on, ended_on, '[)') WITH &&)
                    WHERE (rsbsa_number IS NOT NULL),
                ADD CONSTRAINT memberships_identity_overlap_roster EXCLUDE USING gist
                    (identity_key WITH =, birth_date WITH =, daterange(joined_on, ended_on, '[)') WITH &&)
                    WHERE (identity_key IS NOT NULL AND birth_date IS NOT NULL),
                ADD CONSTRAINT memberships_canonical_identity_required CHECK (birth_date IS NULL OR identity_key IS NOT NULL),
                DROP CONSTRAINT memberships_association_id_user_id_unique,
                DROP CONSTRAINT memberships_association_id_fishr_number_unique,
                DROP CONSTRAINT memberships_association_id_rsbsa_number_unique;
            DROP INDEX assocmap.memberships_open_activation_identity_unique;
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.memberships
                    ADD CONSTRAINT memberships_association_id_user_id_unique UNIQUE (association_id, user_id),
                    ADD CONSTRAINT memberships_association_id_fishr_number_unique UNIQUE (association_id, fishr_number),
                    ADD CONSTRAINT memberships_association_id_rsbsa_number_unique UNIQUE (association_id, rsbsa_number),
                    DROP CONSTRAINT memberships_canonical_identity_required,
                    DROP CONSTRAINT memberships_identity_overlap_user,
                    DROP CONSTRAINT memberships_identity_overlap_fishr,
                    DROP CONSTRAINT memberships_identity_overlap_rsbsa,
                    DROP CONSTRAINT memberships_identity_overlap_roster;
                CREATE UNIQUE INDEX memberships_open_activation_identity_unique
                    ON assocmap.memberships (association_id, identity_key, birth_date) WHERE ended_on IS NULL;
                SQL);
        }

        Schema::table('membership_applications', fn (Blueprint $table) => $table->dropColumn('distinct_identity_review'));
    }
};
