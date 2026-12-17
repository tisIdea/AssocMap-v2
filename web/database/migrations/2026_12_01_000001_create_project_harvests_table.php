<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_harvests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained()->restrictOnDelete();
            $table->date('harvest_date');
            $table->decimal('quantity', 14, 2);
            $table->string('unit', 50);
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->text('remarks')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->index(['project_id', 'harvest_date']);
        });

        $connection = Schema::getConnection();

        if ($connection->getDriverName() === 'pgsql') {
            $connection->unprepared(<<<'SQL'
                ALTER TABLE assocmap.project_harvests
                    ADD CONSTRAINT project_harvests_quantity_check CHECK (quantity > 0 AND quantity <> 'NaN'::numeric),
                    ADD CONSTRAINT project_harvests_unit_check CHECK (unit ~ '[^[:space:]]'),
                    ADD CONSTRAINT project_harvests_date_check CHECK (harvest_date BETWEEN DATE '0001-01-01' AND DATE '9999-12-31'),
                    ENABLE ROW LEVEL SECURITY;
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_harvests');
    }
};
