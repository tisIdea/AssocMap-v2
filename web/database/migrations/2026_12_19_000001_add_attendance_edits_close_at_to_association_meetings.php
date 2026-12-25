<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('association_meetings', function (Blueprint $table) {
            $table->timestampTz('attendance_edits_close_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('association_meetings', function (Blueprint $table) {
            $table->dropColumn('attendance_edits_close_at');
        });
    }
};
