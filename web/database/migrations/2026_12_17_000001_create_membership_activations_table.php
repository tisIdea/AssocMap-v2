<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_activations', function (Blueprint $table) {
            $table->foreignUuid('membership_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->uuid('request_id');
            $table->string('stage', 6);
            $table->string('code_hash', 64)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestampTz('sent_at');
            $table->timestampTz('expires_at');
            $table->boolean('pending_approval')->default(false);
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.membership_activations ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_activations');
    }
};
