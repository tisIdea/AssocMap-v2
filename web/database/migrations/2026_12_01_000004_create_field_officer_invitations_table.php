<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_officer_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('email')->unique();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->foreignUuid('invited_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement('CREATE UNIQUE INDEX users_normalized_email_unique ON users (LOWER(email))');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.field_officer_invitations ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('field_officer_invitations');
        DB::statement('DROP INDEX users_normalized_email_unique');
    }
};
