<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Reporting migration supports PostgreSQL and SQLite only.');
        }
        $name = ($driver === 'pgsql' ? 'assocmap.' : '').'reporting_export_formats';
        Schema::create($name, function (Blueprint $table): void {
            $table->string('code', 4)->primary();
            $table->string('label', 30);
        });
        DB::table($name)->insert([
            ['code' => 'pdf', 'label' => 'PDF'],
            ['code' => 'xlsx', 'label' => 'Excel'],
        ]);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only: reporting format history must be preserved.');
    }
};
