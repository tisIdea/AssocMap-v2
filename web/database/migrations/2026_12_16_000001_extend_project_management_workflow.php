<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('project_acronym', 50)->nullable();
        });
        Schema::table('project_sites', function (Blueprint $table) {
            $table->date('verified_on')->nullable();
        });
        $this->createBatches();
        $this->createStocking();
        Schema::create('project_date_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('changed_by')->constrained('users')->restrictOnDelete();
            $table->string('field', 20);
            $table->date('previous_date')->nullable();
            $table->date('new_date')->nullable();
            $table->text('reason')->nullable();
            $table->timestampTz('changed_at')->useCurrent();
            $table->index(['project_id', 'id']);
        });
        if (DB::getDriverName() === 'pgsql') {
            foreach (['project_date_changes', 'project_input_batches', 'project_batch_receipts', 'project_batch_receipt_lines', 'project_batch_receipt_photos', 'project_stockings'] as $table) {
                DB::statement("ALTER TABLE assocmap.{$table} ENABLE ROW LEVEL SECURITY");
            }
        }
    }

    private function createBatches(): void
    {
        Schema::create('project_input_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('site_id')->nullable();
            $table->foreign(['project_id', 'site_id'])->references(['project_id', 'id'])->on('project_sites')->restrictOnDelete();
            $table->foreignUuid('scheduled_by')->constrained('users')->restrictOnDelete();
            $table->uuid('batch_key');
            $table->date('scheduled_on');
            $table->text('deferred_reason')->nullable();
            $table->unique(['project_id', 'batch_key']);
            $table->unique(['project_id', 'id']);
        });
        Schema::table('project_deliveries', function (Blueprint $table) {
            $table->foreignUuid('input_batch_id')->nullable();
            $table->foreignUuid('approval_input_id')->nullable();
            $table->foreign(['project_id', 'input_batch_id'])->references(['project_id', 'id'])->on('project_input_batches')->restrictOnDelete();
            $table->foreign(['project_id', 'approval_input_id'])->references(['project_id', 'id'])->on('project_deliveries')->restrictOnDelete();
            $table->unique(['input_batch_id', 'approval_input_id']);
            $table->index('approval_input_id');
        });
        Schema::create('project_batch_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('batch_id')->constrained('project_input_batches')->restrictOnDelete();
            $table->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('confirmed_at')->nullable();
            $table->uuid('receipt_key')->unique();
            $table->string('receiver_name', 150);
            $table->date('delivered_on');
            $table->index(['batch_id', 'id']);
        });
        Schema::create('project_batch_receipt_lines', function (Blueprint $table) {
            $table->foreignUuid('receipt_id')->constrained('project_batch_receipts')->restrictOnDelete();
            $table->foreignUuid('delivery_id')->constrained('project_deliveries')->restrictOnDelete();
            $table->decimal('arrived_quantity', 14, 2);
            $table->decimal('accepted_quantity', 14, 2);
            $table->primary(['receipt_id', 'delivery_id']);
        });
        Schema::create('project_batch_receipt_photos', function (Blueprint $table) {
            $table->foreignUuid('receipt_id')->constrained('project_batch_receipts')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('storage_key')->unique();
            $table->string('mime_type', 30);
            $table->char('sha256', 64);
            $table->primary(['receipt_id', 'position']);
            $table->unique(['receipt_id', 'sha256']);
        });
    }

    private function createStocking(): void
    {
        Schema::table('project_production_cycles', function (Blueprint $table) {
            $table->uuid('delivery_id')->nullable()->change();
        });
        Schema::create('project_stockings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('delivery_id');
            $table->foreignUuid('cycle_id');
            $table->foreign(['project_id', 'delivery_id'])->references(['project_id', 'id'])->on('project_deliveries')->restrictOnDelete();
            $table->foreign(['project_id', 'cycle_id'])->references(['project_id', 'id'])->on('project_production_cycles')->restrictOnDelete();
            $table->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
            $table->uuid('stocking_key');
            $table->date('stocked_on');
            $table->decimal('quantity', 14, 2);
            $table->boolean('starts_cycle');
            $table->unique(['project_id', 'stocking_key']);
            $table->index('delivery_id');
            $table->index('cycle_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_date_changes');
        Schema::dropIfExists('project_stockings');
        Schema::table('project_production_cycles', function (Blueprint $table) {
            $table->uuid('delivery_id')->nullable(false)->change();
        });

        Schema::dropIfExists('project_batch_receipt_photos');
        Schema::dropIfExists('project_batch_receipt_lines');
        Schema::dropIfExists('project_batch_receipts');
        Schema::table('project_deliveries', function (Blueprint $table) {
            $table->dropForeign(['project_id', 'approval_input_id']);
            $table->dropForeign(['project_id', 'input_batch_id']);
            $table->dropUnique(['input_batch_id', 'approval_input_id']);
            $table->dropIndex('project_deliveries_approval_input_id_index');
            $table->dropColumn(['approval_input_id', 'input_batch_id']);
        });
        Schema::dropIfExists('project_input_batches');

        Schema::table('project_sites', fn (Blueprint $table) => $table->dropColumn('verified_on'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('project_acronym'));
    }
};
