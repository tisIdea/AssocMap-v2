<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestampTz('roster_identity_verified_at')->nullable();
        });
        Schema::table('membership_activations', function (Blueprint $table): void {
            $table->text('email_change_audit')->nullable();
            $table->string('roster_phone_at_review', 13)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('membership_activations', fn (Blueprint $table) => $table->dropColumn([
            'email_change_audit', 'roster_phone_at_review',
        ]));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('roster_identity_verified_at'));
    }
};
