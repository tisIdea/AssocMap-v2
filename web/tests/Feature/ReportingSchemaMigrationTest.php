<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ReportingSchemaMigrationTest extends TestCase
{
    public function test_reporting_catalog_and_export_history_use_an_isolated_database(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('users', fn (Blueprint $table) => $table->uuid('id')->primary());
        foreach (['2026_12_26_000014_create_reporting_report_types.php',
            '2026_12_26_000015_create_reporting_export_formats.php',
            '2026_12_26_000016_create_reporting_export_events.php'] as $file) {
            $migration = require database_path('migrations/'.$file);
            $migration->up();
        }

        $this->assertSame(10, DB::table('reporting_report_types')->count());
        $this->assertSame(2, DB::table('reporting_export_formats')->count());
        $this->assertTrue(Schema::hasColumns('reporting_export_events', ['id', 'actor_id', 'report_code', 'format', 'generated_at']));
        $this->assertSame(0, DB::table('reporting_export_events')->count());
        $actor = '00000000-0000-7000-8000-000000000001';
        DB::table('users')->insert(['id' => $actor]);
        $event = ['id' => '00000000-0000-7000-8000-000000000002', 'actor_id' => $actor, 'report_code' => 'production', 'format' => 'pdf'];
        DB::table('reporting_export_events')->insert($event);
        try {
            DB::table('reporting_export_events')->where('id', $event['id'])->delete();
            $this->fail('Export history must be append-only.');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertSame(1, DB::table('reporting_export_events')->count());
        }
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('reporting_export_events')->insert(array_replace($event, ['id' => '00000000-0000-7000-8000-000000000003', 'format' => 'bad']));
    }
}
