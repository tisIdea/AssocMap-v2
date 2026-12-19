<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_production_cycles', function (Blueprint $table) {
            $table->foreignId('commodity_id')->nullable()->constrained()->restrictOnDelete();
        });

        Schema::table('project_deliveries', function (Blueprint $table) {
            $table->foreignUuid('cycle_id')->nullable();
            $table->foreign(['project_id', 'cycle_id'])->references(['project_id', 'id'])
                ->on('project_production_cycles')->restrictOnDelete();
            $table->index(['project_id', 'cycle_id']);
        });

        DB::table('project_production_cycles')->update([
            'commodity_id' => DB::table('projects')->select('commodity_id')->whereColumn('projects.id', 'project_production_cycles.project_id'),
        ]);

        DB::table('project_deliveries')->whereIn('id', DB::table('project_production_cycles')->select('delivery_id'))->update([
            'cycle_id' => DB::table('project_production_cycles')->select('id')->whereColumn('delivery_id', 'project_deliveries.id'),
        ]);
    }

    public function down(): void
    {
        Schema::table('project_deliveries', function (Blueprint $table) {
            $table->dropForeign(['project_id', 'cycle_id']);
            $table->dropIndex(['project_id', 'cycle_id']);
            $table->dropColumn('cycle_id');
        });
        Schema::table('project_production_cycles', fn (Blueprint $table) => $table->dropConstrainedForeignId('commodity_id'));
    }
};
