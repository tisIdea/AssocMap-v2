<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('association_meetings', function (Blueprint $table) {
            $table->string('attendance_substitution_reason', 1000)->nullable();
            $table->string('finalization_substitution_reason', 1000)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('association_meetings', function (Blueprint $table) {
            $table->dropColumn(['attendance_substitution_reason', 'finalization_substitution_reason']);
        });
    }
};
