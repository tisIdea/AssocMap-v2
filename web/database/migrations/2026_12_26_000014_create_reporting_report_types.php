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
        $name = ($driver === 'pgsql' ? 'assocmap.' : '').'reporting_report_types';
        Schema::create($name, function (Blueprint $table): void {
            $table->string('code', 40)->primary();
            $table->string('label', 120);
        });
        DB::table($name)->insert([
            ['code' => 'comprehensive', 'label' => 'SAAD Report'],
            ['code' => 'production', 'label' => 'Production and Harvest'],
            ['code' => 'revenue', 'label' => 'Sales and Revenue'],
            ['code' => 'projects', 'label' => 'Project Portfolio'],
            ['code' => 'commodity', 'label' => 'Commodity Performance'],
            ['code' => 'deliveries', 'label' => 'Delivery Accomplishment'],
            ['code' => 'visits', 'label' => 'Monitoring Visits'],
            ['code' => 'issues', 'label' => 'Issues and Corrective Actions'],
            ['code' => 'geography', 'label' => 'Geographic Coverage'],
            ['code' => 'follow-ups', 'label' => 'Needs follow-up'],
        ]);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only: reporting catalog history must be preserved.');
    }
};
