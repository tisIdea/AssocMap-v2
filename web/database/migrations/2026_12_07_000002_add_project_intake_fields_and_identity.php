<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $postgres = DB::getDriverName() === 'pgsql';
        if ($postgres) {
            DB::statement('LOCK TABLE assocmap.projects IN SHARE ROW EXCLUSIVE MODE');
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION assocmap.normalize_project_name(value text) RETURNS text
                LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE
                AS $$ SELECT btrim(regexp_replace(lower(value), '[[:space:]]+', ' ', 'g')) $$;
                SQL);
        }

        $name = $postgres ? 'assocmap.normalize_project_name(project_name)' : $this->sqliteName();
        $projectIds = $postgres ? "string_agg(id::text, ', ' ORDER BY id)" : "group_concat(id, ', ')";
        $duplicates = DB::table('projects')->selectRaw("association_id, commodity_id, {$projectIds} AS project_ids")
            ->groupBy('association_id', 'commodity_id')->groupByRaw($name)->havingRaw('count(*) > 1')
            ->orderBy('association_id')->get();
        if ($duplicates->isNotEmpty()) {
            $report = $duplicates->map(fn ($row) => sprintf(
                'Association %s, commodity %s, project IDs %s',
                $row->association_id, $row->commodity_id ?? '(unset)', $row->project_ids
            ))->implode(PHP_EOL);

            throw new LogicException('Resolve these existing project duplicates before applying the intake migration.'.PHP_EOL.$report);
        }

        Schema::table('projects', function (Blueprint $table) {
            $table->string('estimated_delivery_duration', 100)->nullable();
        });
        Schema::table('project_deliveries', function (Blueprint $table) {
            $table->boolean('from_approval')->default(false);
        });
        $table = $postgres ? 'assocmap.projects' : 'projects';
        DB::statement("CREATE UNIQUE INDEX projects_identity_unique ON {$table} (association_id, {$name}, (coalesce(commodity_id, 0)))");
    }

    private function sqliteName(): string
    {
        $value = 'project_name';
        foreach ([9, 10, 11, 12, 13] as $code) {
            $value = "replace({$value}, char({$code}), ' ')";
        }
        for ($i = 0; $i < 8; $i++) {
            $value = "replace({$value}, '  ', ' ')";
        }

        return "lower(trim({$value}))";
    }

    public function down(): void
    {
        $postgres = DB::getDriverName() === 'pgsql';
        DB::statement($postgres
            ? 'DROP INDEX assocmap.projects_identity_unique'
            : 'DROP INDEX projects_identity_unique');
        if ($postgres) {
            DB::statement('DROP FUNCTION assocmap.normalize_project_name(text)');
        }
        Schema::table('project_deliveries', fn (Blueprint $table) => $table->dropColumn('from_approval'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('estimated_delivery_duration'));
    }
};
