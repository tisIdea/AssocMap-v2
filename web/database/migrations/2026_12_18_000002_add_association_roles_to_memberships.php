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
        Schema::create('association_roles', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('code', 32)->unique();
            $table->string('label', 32);
        });
        DB::table('association_roles')->insert(array_map(
            fn (AssociationPosition $position) => ['id' => $position->id(), 'code' => $position->value, 'label' => $position->label()],
            AssociationPosition::cases(),
        ));

        Schema::table('memberships', function (Blueprint $table): void {
            $table->unsignedSmallInteger('association_role_id')->nullable()->index();
            $table->foreign('association_role_id')->references('id')->on('association_roles')->restrictOnDelete();
            // A backfilled Member still resolves any legacy officer appointment until an explicit edit.
            $table->boolean('association_role_set')->default(false);
        });
        DB::table('memberships')->update(['association_role_id' => AssociationPosition::Member->id()]);
        Schema::table('memberships', function (Blueprint $table): void {
            $table->unsignedSmallInteger('association_role_id')->default(AssociationPosition::Member->id())->nullable(false)->change();
        });

        $officerIds = implode(', ', array_map(fn (string $code) => AssociationPosition::from($code)->id(), AssociationPosition::OFFICER_CODES));
        DB::statement("CREATE UNIQUE INDEX memberships_open_officer_role_unique
            ON memberships (association_id, association_role_id)
            WHERE ended_on IS NULL AND association_role_id IN ({$officerIds})");

        if (DB::getDriverName() === 'pgsql') {
            $this->preventOverlappingOfficerMemberships($officerIds);
            DB::statement('ALTER TABLE association_roles ENABLE ROW LEVEL SECURITY');
        }
    }

    private function preventOverlappingOfficerMemberships(string $officerIds): void
    {
        $extensionSchema = DB::table('pg_catalog.pg_extension as extension')
            ->join('pg_catalog.pg_namespace as namespace', 'namespace.oid', '=', 'extension.extnamespace')
            ->where('extension.extname', 'btree_gist')->value('namespace.nspname');
        DB::select("SELECT pg_catalog.set_config('search_path', pg_catalog.current_setting('search_path') || ', ' || pg_catalog.quote_ident(?), true)", [$extensionSchema]);

        // Dated memberships can still be active before their recorded end date.
        DB::statement("ALTER TABLE memberships ADD CONSTRAINT memberships_officer_role_no_overlap
            EXCLUDE USING gist (association_id WITH =, association_role_id WITH =, daterange(joined_on, ended_on, '[)') WITH &&)
            WHERE (association_role_id IN ({$officerIds}))");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE memberships DROP CONSTRAINT memberships_officer_role_no_overlap');
        }
        DB::statement('DROP INDEX memberships_open_officer_role_unique');
        Schema::table('memberships', function (Blueprint $table): void {
            $table->dropForeign(['association_role_id']);
            $table->dropIndex(['association_role_id']);
            $table->dropColumn(['association_role_id', 'association_role_set']);
        });
        Schema::dropIfExists('association_roles');
    }
};
