<?php

// Checks user persistence behavior.

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserPersistenceTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! $this->usesIsolatedInMemoryDatabase()) {
            throw new \RuntimeException(
                'User persistence tests require SQLite :memory: with no database URL.'
            );
        }
    }

    private function usesIsolatedInMemoryDatabase(): bool
    {
        $usesSqlite = config('database.default') === 'sqlite'
            && config('database.connections.sqlite.driver') === 'sqlite';

        $usesMemoryWithoutUrl = config('database.connections.sqlite.database') === ':memory:'
            && empty(config('database.connections.sqlite.url'));

        return $usesSqlite && $usesMemoryWithoutUrl;
    }

    public function test_factory_creates_a_user_with_required_names_and_safe_defaults(): void
    {
        $user = User::factory()->create()->fresh();

        $this->assertNotEmpty($user->first_name);
        $this->assertNotEmpty($user->last_name);
        $this->assertNull($user->contact_number);
        $this->assertNull($user->staff_role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('password', $user->password));
    }

    public function test_model_hashes_passwords_and_guards_staff_attributes(): void
    {
        $user = User::create([
            'first_name' => 'Sample',
            'last_name' => 'User',
            'email' => 'sample@example.test',
            'password' => 'synthetic-test-password',
            'staff_role' => 'System Administrator',
            'is_active' => false,
        ])->fresh();

        $this->assertNull($user->staff_role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('synthetic-test-password', $user->password));
        $this->assertArrayNotHasKey('password', $user->toArray());

        $user->is_active = false;
        $user->save();

        $this->assertFalse($user->fresh()->is_active);
    }

    public function test_contact_numbers_preserve_leading_zeroes_and_plus_prefixes(): void
    {
        foreach (['09171234567', '+639171234567', null] as $contactNumber) {
            $user = User::factory()->create(['contact_number' => $contactNumber]);

            $this->assertSame($contactNumber, $user->fresh()->contact_number);
        }
    }

    #[DataProvider('requiredNames')]
    public function test_database_requires_each_name(string $attribute): void
    {
        $this->expectException(QueryException::class);

        User::factory()->create([$attribute => null]);
    }

    public static function requiredNames(): array
    {
        return [
            'first name' => ['first_name'],
            'last name' => ['last_name'],
        ];
    }

    public function test_default_seeder_creates_no_accounts(): void
    {
        $this->seed();

        $this->assertDatabaseCount('users', 0);
    }
}
