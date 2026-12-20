<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../ProjectWorkflowConstraints.php';

return new class extends Migration
{
    public function up(): void
    {
        ProjectWorkflowConstraints::driver();

        $postgres = ProjectWorkflowConstraints::driver() === 'pgsql';

        Schema::create('project_sites', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('barangay_id')->index()->constrained('barangays')->restrictOnDelete();
            $table->unique(['project_id', 'id']);
            $table->string('name', 150);
            $table->double('longitude');
            $table->double('latitude');
            $table->foreignUuid('published_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('verified_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->date('verified_on')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
        });

        $longitude = ProjectWorkflowConstraints::column('longitude');
        $latitude = ProjectWorkflowConstraints::column('latitude');
        ProjectWorkflowConstraints::check('project_sites', 'project_sites_cebu_bounds',
            "{$longitude} BETWEEN 123.30 AND 124.67 AND {$latitude} BETWEEN 9.41 AND 11.35");

        if (! $postgres) {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS postgis WITH SCHEMA extensions');
        $extension = DB::selectOne(<<<'SQL'
            SELECT n.nspname FROM pg_catalog.pg_extension e
            JOIN pg_catalog.pg_namespace n ON n.oid = e.extnamespace WHERE e.extname = 'postgis'
            SQL);
        $schema = DB::connection()->getQueryGrammar()->wrap($extension->nspname);

        DB::unprepared(<<<SQL
            ALTER TABLE assocmap.project_sites
                ADD COLUMN geom {$schema}.geometry(Point, 4326)
                    GENERATED ALWAYS AS ({$schema}.st_setsrid({$schema}.st_makepoint(longitude, latitude), 4326)) STORED NOT NULL,
                ADD CONSTRAINT project_sites_publication_check CHECK (
                    (published_at IS NULL AND published_by IS NULL)
                    OR (published_at IS NOT NULL AND published_by IS NOT NULL AND archived_at IS NULL)
                ),
                ENABLE ROW LEVEL SECURITY;
            CREATE INDEX project_sites_published_idx ON assocmap.project_sites (id) WHERE published_at IS NOT NULL AND archived_at IS NULL;
            SQL);
    }

    public function down(): void
    {
        ProjectWorkflowConstraints::driver();

        Schema::dropIfExists('project_sites');
    }
};
