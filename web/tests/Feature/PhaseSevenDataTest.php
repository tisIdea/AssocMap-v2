<?php

namespace Tests\Feature;

use App\Services\Reporting\PhaseSevenData;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PhaseSevenDataTest extends TestCase
{
    public function test_guest_is_denied_before_any_reporting_query(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        DB::enableQueryLog();
        try {
            app(PhaseSevenData::class)->records();
            $this->fail('A guest must not access reporting rows.');
        } catch (AuthorizationException) {
            $this->assertSame([], DB::getQueryLog());
        }
    }
}
