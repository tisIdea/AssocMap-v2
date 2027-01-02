<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Match the deployed UUID keys, while keeping the isolated SQLite legacy fixture usable.
        $uuid = Schema::getColumnType('association_meetings', 'id') === 'uuid';
        $key = static fn (Blueprint $table, string $name) => $uuid ? $table->uuid($name) : $table->unsignedBigInteger($name);

        Schema::create('attendance_tracking_grants', function (Blueprint $table) use ($key) {
            $table->uuid('id')->primary();
            $key($table, 'application_id');
            $table->foreign('application_id')->references('id')->on('membership_applications')->restrictOnDelete();
            $table->string('credential_digest', 64);
            $table->string('session_digest', 64);
            $table->timestampTz('expires_at');
            $table->timestampTz('idle_until');
            $table->timestampTz('revoked_at')->nullable();
            $table->index(['expires_at', 'revoked_at']);
        });
        Schema::create('qr_attendance_sessions', function (Blueprint $table) use ($key) {
            $table->uuid('id')->primary();
            $key($table, 'association_id');
            $key($table, 'meeting_id')->unique();
            $key($table, 'opened_by');
            $key($table, 'closed_by')->nullable();
            $table->timestampTz('opened_at');
            $table->timestampTz('closes_at');
            $table->timestampTz('closed_at')->nullable();
            $table->unique(['association_id', 'id']);
            $table->foreign(['association_id', 'meeting_id'])->references(['association_id', 'id'])->on('association_meetings')->restrictOnDelete();
            $table->foreign('opened_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('closed_by')->references('id')->on('users')->restrictOnDelete();
        });
        Schema::create('qr_attendance_roster', function (Blueprint $table) use ($key) {
            $table->uuid('id')->primary();
            $key($table, 'association_id');
            $table->uuid('session_id');
            $key($table, 'application_id');
            $table->foreign(['association_id', 'session_id'])->references(['association_id', 'id'])->on('qr_attendance_sessions')->restrictOnDelete();
            $table->foreign(['association_id', 'application_id'])->references(['association_id', 'id'])->on('membership_applications')->restrictOnDelete();
            $table->unique(['session_id', 'application_id']);
            $table->uuid('grant_id')->nullable();
            $table->foreign('grant_id')->references('id')->on('attendance_tracking_grants')->restrictOnDelete();
            $table->string('token_digest', 64)->nullable()->unique();
            $table->string('reserved_token_digest', 64)->nullable()->unique();
            $table->timestampTz('token_expires_at')->nullable();
            $table->uuid('receipt_grant_id')->nullable();
            $table->foreign('receipt_grant_id')->references('id')->on('attendance_tracking_grants')->restrictOnDelete();
            $table->string('receipt_digest', 64)->nullable()->unique();
            $table->string('secretary_session_digest', 64)->nullable();
            $key($table, 'scanned_by')->nullable();
            $table->foreign('scanned_by')->references('id')->on('users')->restrictOnDelete();
            $table->timestampTz('receipt_expires_at')->nullable();
            $table->timestampTz('checked_in_at')->nullable();
            $table->index('token_expires_at');
        });
        if (DB::getDriverName() === 'pgsql') {
            foreach (['attendance_tracking_grants', 'qr_attendance_sessions', 'qr_attendance_roster'] as $table) {
                DB::statement("ALTER TABLE assocmap.{$table} ENABLE ROW LEVEL SECURITY");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_attendance_roster');
        Schema::dropIfExists('qr_attendance_sessions');
        Schema::dropIfExists('attendance_tracking_grants');
    }
};
