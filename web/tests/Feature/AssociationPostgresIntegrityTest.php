<?php

namespace Tests\Feature;

use App\Models\Association;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\AssociationEstablishmentTestCase;

class AssociationPostgresIntegrityTest extends AssociationEstablishmentTestCase
{
    public function test_postgresql_coverage_constraints_accept_the_complete_registration(): void
    {
        $this->requirePostgres();
        $preview = $this->preview($this->roster());
        $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 2)->assertRedirectContains('/admin/associations/');

        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');

        $this->assertDatabaseCount('associations', 1);
        $this->assertDatabaseCount('field_assignments', 1);
        $this->assertDatabaseCount('memberships', 15);
        $this->assertDatabaseCount('officer_terms', 1);
    }

    public function test_postgresql_late_coverage_rejection_rolls_back_the_complete_registration(): void
    {
        $this->requirePostgres();
        $preview = $this->preview($this->roster());
        Log::spy();
        DB::listen(function (QueryExecuted $query): void {
            if (! str_starts_with($query->sql, 'insert into "officer_terms" ')) {
                return;
            }

            // The President term is the final write. Introduce a gap before the transaction can finish.
            $this->assertDatabaseCount('memberships', 15);
            $this->assertDatabaseCount('officer_terms', 1);
            DB::table('field_assignments')->where('association_id', Association::query()->sole()->id)
                ->update(['starts_on' => '2026-11-29']);
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        });

        $response = $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 2)->assertInternalServerError();
        $this->assertPrivateFailure($response, 'admin.associations.store');
        $this->assertNothingEstablished();
    }

    private function requirePostgres(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('This check needs PostgreSQL deferred coverage constraints.');
        }
    }
}
