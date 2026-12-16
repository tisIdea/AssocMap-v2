<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('associations', function (Blueprint $table): void {
            // Existing associations remain valid until an administrator adds a description.
            $table->text('description')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('associations', function (Blueprint $table): void {
            $table->dropColumn('description');
        });
    }
};
