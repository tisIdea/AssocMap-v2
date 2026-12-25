<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $postgres = DB::getDriverName() === 'pgsql';
        DB::table('association_meetings')->where('qualifies_for_membership', true)->whereNull('attendance_edits_close_at')
            ->select('id', 'starts_at')->chunkById(200, function ($meetings) use ($postgres): void {
                foreach ($meetings as $meeting) {
                    $deadline = CarbonImmutable::parse($meeting->starts_at, 'UTC')
                        ->tz('Asia/Manila')->startOfDay()->addDay()->utc();

                    DB::table('association_meetings')->where('id', $meeting->id)->whereNull('attendance_edits_close_at')->update([
                        'attendance_edits_close_at' => $postgres ? $deadline->toIso8601String() : $deadline->toDateTimeString(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Preserve active deadlines until the column migration is rolled back.
    }
};
