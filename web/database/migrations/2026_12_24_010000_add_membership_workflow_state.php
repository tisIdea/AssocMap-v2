<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('associations', function (Blueprint $table) {
            $table->timestampTz('membership_intake_closed_at')->nullable();
        });

        Schema::table('association_meetings', function (Blueprint $table) {
            $table->timestampTz('attendance_submitted_at')->nullable();
            $table->foreignId('attendance_submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('late_attendance_reason', 1000)->nullable();
        });

        Schema::table('meeting_attendance', function (Blueprint $table) {
            // Existing rows represent people who were marked present.
            $table->boolean('present')->default(true);
        });

        Schema::table('membership_applications', function (Blueprint $table) {
            $table->string('applicant_decline_reason_code', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('membership_applications', fn (Blueprint $table) => $table->dropColumn('applicant_decline_reason_code'));
        Schema::table('meeting_attendance', fn (Blueprint $table) => $table->dropColumn('present'));
        Schema::table('association_meetings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attendance_submitted_by');
            $table->dropColumn(['attendance_submitted_at', 'late_attendance_reason']);
        });
        Schema::table('associations', fn (Blueprint $table) => $table->dropColumn('membership_intake_closed_at'));
    }
};
