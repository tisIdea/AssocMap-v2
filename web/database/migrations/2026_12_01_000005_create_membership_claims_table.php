<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_claims', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('association_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('membership_id')->nullable()->index();
            $table->foreign(['association_id', 'membership_id'])->references(['association_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreignUuid('requested_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('approved_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->string('first_name');
            $table->string('middle_name')->nullable();
            $table->string('last_name');
            $table->string('email');
            $table->string('review_reason', 40);
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['association_id', 'email']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.membership_claims ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_claims');
    }
};
