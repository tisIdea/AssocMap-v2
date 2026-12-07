<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_application_daily_sequences', function (Blueprint $table) {
            $table->date('application_date')->primary();
            $table->unsignedBigInteger('last_number');
        });
        Schema::table('membership_applications', function (Blueprint $table) {
            $table->string('tracking_number', 60)->nullable()->unique();
            $table->string('tracking_access_hash')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('membership_applications', function (Blueprint $table) {
            $table->dropUnique(['tracking_number']);
            $table->dropColumn(['tracking_number', 'tracking_access_hash']);
        });
        Schema::dropIfExists('membership_application_daily_sequences');
    }
};
