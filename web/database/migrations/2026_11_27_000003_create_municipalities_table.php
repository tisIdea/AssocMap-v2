<?php

// Creates the municipalities table.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('municipalities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('province_id')->index()->constrained()->restrictOnDelete();
            $table->string('psgc_code', 10)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        // Schema Builder uses the configured assocmap search_path on PostgreSQL.
        // Keep Data API access denied unless explicit policies are introduced.
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            Schema::getConnection()->statement('ALTER TABLE assocmap.municipalities ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('municipalities');
    }
};

