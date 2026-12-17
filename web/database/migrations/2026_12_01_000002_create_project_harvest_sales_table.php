<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_harvest_sales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('harvest_id')->constrained('project_harvests')->restrictOnDelete();
            $table->date('sale_date');
            $table->decimal('quantity_sold', 14, 2);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('gross_revenue', 26, 2)->storedAs('round(quantity_sold * unit_price, 2)');
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->index(['harvest_id', 'sale_date']);
        });

        $connection = Schema::getConnection();

        if ($connection->getDriverName() === 'pgsql') {
            $connection->unprepared(<<<'SQL'
                ALTER TABLE assocmap.project_harvest_sales
                    ADD CONSTRAINT project_harvest_sales_quantity_check CHECK (quantity_sold > 0 AND quantity_sold <> 'NaN'::numeric),
                    ADD CONSTRAINT project_harvest_sales_unit_price_check CHECK (unit_price >= 0 AND unit_price <> 'NaN'::numeric),
                    ADD CONSTRAINT project_harvest_sales_date_check CHECK (sale_date BETWEEN DATE '0001-01-01' AND DATE '9999-12-31'),
                    ENABLE ROW LEVEL SECURITY;
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_harvest_sales');
    }
};
