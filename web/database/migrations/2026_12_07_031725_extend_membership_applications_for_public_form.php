<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('associations', 'membership_applications_open')) {
            Schema::table('associations', function (Blueprint $table) {
                $table->boolean('membership_applications_open')->default(false);
            });
        }
        foreach (['association_id', 'first_name', 'last_name', 'birth_date', 'contact_email', 'status', 'consented_at'] as $column) {
            if (! Schema::hasColumn('membership_applications', $column)) {
                throw new RuntimeException('The membership applications table does not match the shared review workflow; reconcile it before migrating.');
            }
        }
        Schema::table('membership_applications', function (Blueprint $table) {
            // Keep existing shared-workflow records valid.
            $table->uuid('reference')->nullable()->unique();
            $table->longText('encrypted_details')->nullable();
            $table->longText('encrypted_documents')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('membership_applications', function (Blueprint $table) {
            $table->dropUnique(['reference']);
            $table->dropColumn(['reference', 'encrypted_details', 'encrypted_documents']);
        });
    }
};
