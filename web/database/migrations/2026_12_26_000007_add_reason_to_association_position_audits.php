<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('association_position_audits', function (Blueprint $table): void {
            $table->string('reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve officer history. Apply a forward migration instead.');
    }
};
