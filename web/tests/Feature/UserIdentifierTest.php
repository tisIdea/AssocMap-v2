<?php

// Covers account identifiers across the legacy and final database schemas.

namespace Tests\Feature;

use App\Models\FieldAssignment;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserIdentifierTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() === 'pgsql') {
            $this->assertSame('assocmap_roster_test', DB::connection()->getDatabaseName());
            DB::beginTransaction();
            DB::statement('CREATE SCHEMA IF NOT EXISTS assocmap');
        } else {
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        }
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql' && DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_numeric_user_identifiers_remain_database_generated(): void
    {
        $this->createUsersTable(false);
        $user = $this->newUser('numeric@example.test');
        $user->saveOrFail();

        $this->assertSame('1', (string) $user->getKey());
        $this->assertNotNull(User::find($user->getKey()));
    }

    public function test_postgresql_uuid_user_identifiers_are_created_without_a_database_default(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires the isolated PostgreSQL runner.');
        }

        $this->createUsersTable(true);
        $user = $this->newUser('uuid@example.test');
        $user->saveOrFail();

        $this->assertTrue(Str::isUuid($user->getKey()));
        $this->assertNotNull(User::find($user->getKey()));
        // findMany starts from an empty model, like eager-loaded relationships do.
        $this->assertSame($user->getKey(), User::findMany([$user->getKey()])->sole()->getKey());

        Schema::create('field_assignments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('field_officer_id');
        });
        DB::table('field_assignments')->insert(['field_officer_id' => $user->getKey()]);
        $this->assertSame($user->getKey(), FieldAssignment::with('officer')->sole()->officer->getKey());

        // Explicit trusted IDs are retained when creating an account.
        $explicit = $this->newUser('explicit@example.test');
        $explicit->id = (string) Str::uuid();
        $expected = $explicit->id;
        $explicit->saveOrFail();
        $this->assertSame($expected, $explicit->getKey());
    }

    private function createUsersTable(bool $uuid): void
    {
        Schema::create('users', function (Blueprint $table) use ($uuid): void {
            $uuid ? $table->uuid('id')->primary() : $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });
    }

    private function newUser(string $email): User
    {
        return new User(['first_name' => 'Test', 'last_name' => 'User', 'email' => $email, 'password' => 'test-password']);
    }
}
