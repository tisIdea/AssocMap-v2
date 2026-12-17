<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $postgres = DB::getDriverName() === 'pgsql';

        Schema::create('name_suffixes', function (Blueprint $table) use ($postgres) {
            $id = $table->uuid('id')->primary();
            if ($postgres) {
                $id->default(DB::raw('gen_random_uuid()'));
            }
            $table->string('label', 30)->unique();
            $table->unsignedSmallInteger('sort_order');
        });

        if ($postgres) {
            DB::statement('ALTER TABLE assocmap.name_suffixes ENABLE ROW LEVEL SECURITY');
        }

        Schema::table('membership_applications', function (Blueprint $table) {
            $table->foreignUuid('name_suffix_id')->nullable()->index()->constrained('name_suffixes')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('membership_applications', function (Blueprint $table) {
            $table->dropForeign(['name_suffix_id']);
            $table->dropIndex(['name_suffix_id']);
            $table->dropColumn('name_suffix_id');
        });
        Schema::dropIfExists('name_suffixes');
    }
};
