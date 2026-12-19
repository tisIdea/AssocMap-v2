<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('associations', function (Blueprint $table) {
            $table->boolean('membership_applications_open')->default(false);
        });

        Schema::create('membership_applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('association_id')->constrained()->restrictOnDelete();
            $table->string('first_name');
            $table->string('middle_name')->nullable();
            $table->string('last_name');
            $table->string('suffix', 30)->nullable();
            $table->date('birth_date');
            $table->string('contact_email', 254);
            $table->string('contact_number', 30)->nullable();
            $table->string('fishr_number', 100)->nullable();
            $table->string('rsbsa_number', 100)->nullable();
            $table->enum('status', ['submitted', 'verified', 'approved', 'declined'])->default('submitted');
            $table->foreignUuid('verified_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('verified_at')->nullable();
            $table->foreignUuid('decided_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decline_reason')->nullable();
            $table->foreignUuid('membership_id')->nullable()->unique();
            $table->foreign(['association_id', 'membership_id'])->references(['association_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->timestampTz('consented_at');
            $table->unique(['association_id', 'contact_email']);
            $table->index(['association_id', 'status', 'id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.membership_applications
                    ADD CONSTRAINT membership_application_verification_check CHECK (
                        (status = 'submitted' AND verified_by IS NULL AND verified_at IS NULL)
                        OR (status <> 'submitted' AND verified_by IS NOT NULL AND verified_at IS NOT NULL)
                    ),
                    ADD CONSTRAINT membership_application_decision_check CHECK (
                        (status IN ('submitted', 'verified') AND membership_id IS NULL AND decided_by IS NULL
                            AND decided_at IS NULL AND decline_reason IS NULL)
                        OR (status = 'approved' AND membership_id IS NOT NULL AND decided_by IS NOT NULL
                            AND decided_at IS NOT NULL AND decline_reason IS NULL)
                        OR (status = 'declined' AND membership_id IS NULL AND decided_by IS NOT NULL
                            AND decided_at IS NOT NULL AND decline_reason IS NOT NULL)
                    ),
                    ENABLE ROW LEVEL SECURITY;
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_applications');
        Schema::table('associations', fn (Blueprint $table) => $table->dropColumn('membership_applications_open'));
    }
};
