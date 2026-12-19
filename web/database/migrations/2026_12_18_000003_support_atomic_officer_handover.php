<?php

use App\Models\AssociationPosition;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table): void {
            $table->date('association_role_starts_on')->nullable();
        });
        Schema::create('association_position_audits', function (Blueprint $table): void {
            $table->id();
            $table->uuid('association_id');
            $table->uuid('membership_id');
            $table->uuid('user_id')->nullable();
            $table->uuid('actor_id');
            $table->string('previous_position', 32);
            $table->string('position', 32);
            $table->timestampTz('created_at');
            $table->index(['association_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE association_position_audits ENABLE ROW LEVEL SECURITY');
            $this->setTermsDateCheck(allowSameDay: true);
            $this->setMembershipExclusion(usePositionStart: true);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->setTermsDateCheck(allowSameDay: false);
            $this->setMembershipExclusion(usePositionStart: false);
        }
        Schema::table('memberships', fn (Blueprint $table) => $table->dropColumn('association_role_starts_on'));
        Schema::dropIfExists('association_position_audits');
    }

    private function setTermsDateCheck(bool $allowSameDay): void
    {
        $comparison = $allowSameDay ? '>=' : '>';
        DB::statement("ALTER TABLE officer_terms DROP CONSTRAINT officer_terms_dates_check,
            ADD CONSTRAINT officer_terms_dates_check CHECK (ends_on IS NULL OR ends_on {$comparison} starts_on)");
    }

    private function setMembershipExclusion(bool $usePositionStart): void
    {
        $extensionSchema = DB::table('pg_catalog.pg_extension as extension')
            ->join('pg_catalog.pg_namespace as namespace', 'namespace.oid', '=', 'extension.extnamespace')
            ->where('extension.extname', 'btree_gist')->value('namespace.nspname');
        DB::select("SELECT pg_catalog.set_config('search_path', pg_catalog.current_setting('search_path') || ', ' || pg_catalog.quote_ident(?), true)", [$extensionSchema]);

        $officerIds = implode(', ', array_map(fn (string $code) => AssociationPosition::from($code)->id(), AssociationPosition::OFFICER_CODES));
        $start = $usePositionStart ? 'coalesce(association_role_starts_on, joined_on)' : 'joined_on';
        DB::statement("ALTER TABLE memberships DROP CONSTRAINT memberships_officer_role_no_overlap,
            ADD CONSTRAINT memberships_officer_role_no_overlap
            EXCLUDE USING gist (association_id WITH =, association_role_id WITH =, daterange({$start}, ended_on, '[)') WITH &&)
            WHERE (association_role_id IN ({$officerIds}))");
    }
};
