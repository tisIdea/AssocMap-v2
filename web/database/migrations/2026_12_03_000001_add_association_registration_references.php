<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('associations', function (Blueprint $table) {
            $table->string('acronym', 50)->nullable();
        });

        Schema::create('association_registration_references', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('association_id')->unique()->constrained()->restrictOnDelete();
            $table->enum('issuing_agency', ['DOLE', 'SEC', 'CDA']);
            $table->string('registration_number', 150);
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->timestamps();
            $table->unique(['issuing_agency', 'registration_number'], 'association_registration_agency_number_unique');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.association_registration_references ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('association_registration_references');
        Schema::table('associations', function (Blueprint $table) {
            $table->dropColumn('acronym');
        });
    }
};
