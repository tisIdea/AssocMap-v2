<?php

// Stores application references, encrypted details, and review status.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_applications', function (Blueprint $table) {
            $table->id();
            $table->uuid('reference')->unique();
            $table->foreignId('association_id')->constrained('associations')->restrictOnDelete();
            $table->longText('encrypted_details');
            $table->longText('encrypted_documents');
            $table->string('status')->default('pending_review');
            $table->timestamps();
        });
        if (DB::getDriverName() === 'pgsql') {
            // Keep application rows subject to the database's row-level security.
            DB::statement('ALTER TABLE assocmap.membership_applications ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_applications');
    }
};
