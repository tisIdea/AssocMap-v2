<?php

// Creates the memberships table.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memberships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('association_id')->constrained('associations')->restrictOnDelete();
            $table->foreignUuid('user_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->string('first_name');
            $table->string('middle_name')->nullable();
            $table->string('last_name');
            $table->string('suffix', 30)->nullable();
            $table->string('rsbsa_number', 100)->nullable();
            $table->string('fishr_number', 100)->nullable();
            $table->index('rsbsa_number');
            $table->index('fishr_number');
            $table->date('joined_on')->useCurrent();
            $table->date('ended_on')->nullable();
            $table->unique(['association_id', 'user_id']);
            $table->unique(['association_id', 'id']);
            $table->unique(['association_id', 'rsbsa_number']);
            $table->unique(['association_id', 'fishr_number']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.memberships
                    ADD CONSTRAINT memberships_dates_check CHECK (ended_on IS NULL OR ended_on > joined_on),
                    ADD CONSTRAINT memberships_rsbsa_number_check
                        CHECK (rsbsa_number IS NULL OR (rsbsa_number = btrim(rsbsa_number) AND rsbsa_number <> '')),
                    ADD CONSTRAINT memberships_fishr_number_check
                        CHECK (fishr_number IS NULL OR (fishr_number = btrim(fishr_number) AND fishr_number <> ''));
                CREATE INDEX memberships_claim_name_idx ON assocmap.memberships
                    (association_id, LOWER(TRIM(first_name)), LOWER(TRIM(last_name)));
                CREATE INDEX memberships_review_name_idx ON assocmap.memberships
                    ((LOWER(TRIM(first_name)) || '|' || LOWER(TRIM(last_name))));
                ALTER TABLE assocmap.memberships ENABLE ROW LEVEL SECURITY;
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
    }
};
