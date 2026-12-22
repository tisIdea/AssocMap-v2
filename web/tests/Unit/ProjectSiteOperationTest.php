<?php

namespace Tests\Unit;

use App\Services\Project\DomainRuleException;
use App\Services\Project\SiteOperation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Mockery;
use PDOException;
use PHPUnit\Framework\TestCase;

final class ProjectSiteOperationTest extends TestCase
{
    public function test_operation_metadata_normalizes_the_uuid_and_binds_the_values(): void
    {
        $key = '0F9900B8-7D63-470E-A646-C79398DA128A';
        $first = new SiteOperation($key, ['2026-12-22', 'Ready']);
        $same = new SiteOperation(strtolower($key), ['2026-12-22', 'Ready']);
        self::assertSame(strtolower($key), $first->metadata()['operation_key']);
        self::assertSame($first->metadata(), $same->metadata());
        $same->ensureMatches($first->metadata()['request_fingerprint']);

        $changed = new SiteOperation($key, ['2026-12-22', 'Needs repairs']);
        $this->expectException(DomainRuleException::class);
        $changed->ensureMatches($first->metadata()['request_fingerprint']);
    }

    public function test_named_operation_collision_retries_the_transaction_and_returns_the_winner(): void
    {
        $database = Mockery::mock();
        $database->shouldReceive('transaction')->once()->ordered()
            ->andThrow($this->uniqueViolation('project_sites_operation_unique'));
        $database->shouldReceive('transaction')->once()->ordered()->andReturnUsing(fn ($write) => $write());
        DB::swap($database);

        self::assertSame('original-id', SiteOperation::write(fn () => 'original-id', 'project_sites_operation_unique'));
    }

    public function test_unrelated_uniqueness_violation_is_not_retried(): void
    {
        $database = Mockery::mock();
        $failure = $this->uniqueViolation('project_sites_pkey');
        $database->shouldReceive('transaction')->once()->andThrow($failure);
        DB::swap($database);

        $this->expectExceptionObject($failure);
        SiteOperation::write(fn () => 'unused', 'project_sites_operation_unique');
    }

    protected function tearDown(): void
    {
        DB::clearResolvedInstance('db');
        Mockery::close();
        parent::tearDown();
    }

    private function uniqueViolation(string $index): UniqueConstraintViolationException
    {
        $cause = new PDOException;
        $cause->errorInfo = ['23505', 7, 'duplicate key value violates unique constraint "'.$index.'"'];

        return new UniqueConstraintViolationException('pgsql', 'insert into project_sites', [], $cause);
    }
}
