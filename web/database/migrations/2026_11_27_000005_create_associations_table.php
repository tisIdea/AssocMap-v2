<?php

// Creates the associations table.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('associations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('name');
            $table->foreignId('barangay_id')->index()->constrained('barangays')->restrictOnDelete();
            $table->date('established_on')->nullable();
            $table->date('coverage_from')->useCurrent();
            $table->foreignUuid('created_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.associations
                    ALTER COLUMN coverage_from SET DEFAULT ((now() AT TIME ZONE 'Asia/Manila')::date);
                ALTER TABLE assocmap.associations ENABLE ROW LEVEL SECURITY;
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('associations');
    }
};
