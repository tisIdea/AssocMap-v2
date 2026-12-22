<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_receipt_operations', function (Blueprint $table): void {
            $table->uuid('project_id');
            $table->foreignUuid('actor_id')->index()->constrained('users')->restrictOnDelete();
            $table->enum('action', ['record', 'additional', 'correct']);
            $table->uuid('operation_key');
            $table->char('request_fingerprint', 64);
            $table->uuid('input_id');
            $table->uuid('receipt_id')->unique();

            $table->primary(['project_id', 'actor_id', 'action', 'operation_key'], 'receipt_operations_scope');
            $table->index(['project_id', 'input_id']);
            $table->foreign(['project_id', 'input_id'], 'receipt_operations_input_fk')
                ->references(['project_id', 'id'])->on('project_inputs')->restrictOnDelete();
            $table->foreign(['input_id', 'receipt_id'], 'receipt_operations_receipt_fk')
                ->references(['input_id', 'id'])->on('project_input_receipts')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.project_receipt_operations ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_receipt_operations');
    }
};
