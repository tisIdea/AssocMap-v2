<?php

namespace Tests\Feature;

use App\Mail\AccountMessage;
use App\Models\AccountStatus;
use App\Models\Membership;
use App\Models\User;
use App\Jobs\SendAccountMail;
use Illuminate\Support\Facades\Bus;
use App\Support\UuidRecord;
use Database\Seeders\CebuBarangaySeeder;
use Database\Seeders\CebuGeographySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Process\Process;
use Tests\Support\RefreshAssocMapDatabase;
use Tests\Support\UuidFixtures;
use Tests\TestCase;

class MembershipAccountTest extends TestCase
{
    use RefreshAssocMapDatabase;

    private string $today;

    private User $admin;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $this->admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->officer = User::factory()->create(['staff_role' => 'field_officer']);
        $this->today = now('Asia/Manila')->toDateString();
    }

    private const EMAIL = 'jane@example.test';
    private const OLD = 'old@example.test';
    private const PASSWORD = 'local-password-123';
    private const BIRTH = '1990-01-20';

    public function test_matching_mailbox_activates_and_signs_in_as_member(): void
    {
        [$association, $member] = $this->roster('Matching association', 1, ' JANE@example.test ');
        $this->lookup($association)->assertRedirect(route('account.signup'));
        $this->sendCode()->assertRedirect(route('account.signup'));
        $code = $this->code(self::EMAIL);
        $this->verify($code)->assertRedirect(route('account.login'));
        $owner = User::query()->where('email', self::EMAIL)->sole();
        $this->assertSame(AccountStatus::Active, $owner->status);
        $this->assertDatabaseHas('memberships', ['id' => $member, 'user_id' => $owner->id, 'contact_email' => self::EMAIL]);
        $this->verify($code)->assertSessionHasErrors('activation');
        $this->lookup($association)->assertSessionHasErrors('activation');
        $this->post(route('account.login.store'), ['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertRedirect(route('member.index'));
    }

    public function test_missing_roster_email_activates_and_sets_roster_email(): void
    {
        [$association, $member] = $this->roster('No email', 1, null);
        $this->lookup($association);
        $this->sendCode();
        $this->verify($this->code(self::EMAIL))->assertRedirect(route('account.login'));
        $this->assertDatabaseHas('memberships', ['id' => $member, 'contact_email' => self::EMAIL]);
        $this->assertDatabaseHas('membership_activations', ['membership_id' => $member, 'pending_approval' => false]);
        $this->assertSame(AccountStatus::Active, User::query()->where('email', self::EMAIL)->sole()->status);
    }

    public function test_changed_email_requires_both_mailboxes_and_admin_approval(): void
    {
        [$association, $member] = $this->roster('Approval', 1, self::OLD);
        $this->pending($association, $member);
        $owner = User::query()->where('email', self::EMAIL)->sole();
        $this->assertSame(AccountStatus::Invited, $owner->status);
        $this->post(route('account.login.store'), ['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertSessionHasErrors();
        $this->assertGuest();
        $this->actingAs($this->officer)->post(route('admin.claims.activations.approve', $member))->assertForbidden();
        $this->post(route('admin.claims.activations.reject', $member))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.claims.index'))->assertOk()->assertSee('Approve sign-up');
        $this->post(route('admin.claims.activations.approve', $member))->assertRedirect(route('admin.claims.index'));
        $this->assertDatabaseHas('memberships', ['id' => $member, 'contact_email' => self::EMAIL, 'user_id' => $owner->id]);
        $this->assertSame(AccountStatus::Active, $owner->fresh()->status);
    }

    public function test_an_old_mailbox_code_cannot_verify_a_new_signup_email_challenge(): void
    {
        [$association] = $this->roster('Cross-stage replay', 1, self::OLD);
        $this->lookup($association);
        $this->sendCode();
        $this->verify($this->code(self::EMAIL))->assertRedirect(route('account.signup'));
        $this->sendCode();
        $oldCode = $this->code(self::OLD);

        $this->travel(61)->seconds();
        $this->lookup($association);
        $this->sendCode()->assertSessionHasNoErrors();
        $this->verify($oldCode)->assertSessionHasErrors('activation');
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);
    }

    public function test_admin_rejection_releases_the_roster_and_signup_email(): void
    {
        [$association, $member] = $this->roster('Rejection', 1, self::OLD);
        $this->pending($association, $member);
        $owner = User::query()->where('email', self::EMAIL)->sole();
        $this->actingAs($this->admin)->post(route('admin.claims.activations.reject', $member))->assertRedirect(route('admin.claims.index'));
        $this->assertNotNull($owner->fresh()->activation_rejected_at);
        $this->assertSame(AccountStatus::Suspended, $owner->fresh()->status);
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);
        $this->assertDatabaseHas('memberships', ['id' => $member, 'contact_email' => self::OLD, 'user_id' => null]);
        $this->post('/logout');
        $this->lookup($association)->assertRedirect(route('account.signup'));
        $this->sendCode()->assertSessionHasNoErrors();
    }

    public function test_full_identity_requires_exact_optional_fields_and_normalizes_accents(): void
    {
        [$association, $member] = $this->roster('Identity', 1, self::EMAIL);
        Membership::findOrFail($member)->forceFill(['first_name' => "Jos\u{00E9}", 'middle_name' => 'De  la', 'suffix' => 'Jr.'])->save();
        UuidFixtures::insert(DB::table('memberships'), [
            'association_id' => $association, 'first_name' => 'Jos?', 'middle_name' => 'De la', 'last_name' => 'Roe',
            'suffix' => 'Sr.', 'birth_date' => self::BIRTH, 'joined_on' => $this->today,
            'identity_key' => \App\Support\RosterIdentity::key(['first_name' => 'Jos?', 'middle_name' => 'De la', 'last_name' => 'Roe', 'suffix' => 'Sr.']),
        ]);
        $identity = ['first_name' => "JOSE\u{0301}", 'middle_name' => ' de la ', 'suffix' => ' JR '];
        foreach ([['birth_date' => '1990-01-21'], ['middle_name' => ''], ['suffix' => '']] as $different) {
            $this->lookup($association, $different + $identity)->assertSessionHasErrors('activation');
        }
        Mail::assertNothingSent();
        $this->lookup($association, $identity)->assertRedirect(route('account.signup'));
        $this->assertSame($member, session('membership_activation.membership_id'));
    }

    public function test_later_steps_without_a_match_and_roster_changes_are_refused(): void
    {
        $this->sendCode()->assertSessionHasErrors('activation');
        $this->verify('000000')->assertSessionHasErrors('activation');
        [$association, $member] = $this->roster('Changed roster', 1, null);
        $this->lookup($association);
        $this->sendCode();
        $code = $this->code(self::EMAIL);
        DB::table('memberships')->where('id', $member)->update(['contact_email' => self::OLD]);
        $this->verify($code)->assertSessionHasErrors('activation');
        $this->assertDatabaseHas('memberships', ['id' => $member, 'contact_email' => self::OLD, 'user_id' => null]);
        DB::table('memberships')->where('id', $member)->update(['ended_on' => now()->addDay()->toDateString()]);
        $this->travel(2)->days();
        $this->lookup($association)->assertSessionHasErrors('activation');
    }

    public function test_expiry_attempt_limit_and_resend_cooldown(): void
    {
        [$association] = $this->roster('OTP limits', 1, self::EMAIL);
        $this->lookup($association);
        $this->sendCode();
        $code = $this->code(self::EMAIL);
        $this->sendCode()->assertStatus(429);
        $wrong = $code === '000000' ? '000001' : '000000';
        for ($index = 0; $index < 5; $index++) {
            $this->verify($wrong)->assertSessionHasErrors('activation');
        }
        $this->verify($code)->assertSessionHasErrors('activation');
        $this->travel(61)->seconds();
        $this->sendCode()->assertSessionHasNoErrors();
        $new = $this->code(self::EMAIL);
        $this->assertNotSame($code, $new);
        $this->travel(11)->minutes();
        $this->verify($new)->assertSessionHasErrors('activation');
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);
    }

    public function test_failed_queued_otp_releases_cooldown_and_invalidates_code(): void
    {
        Bus::fake([SendAccountMail::class]);
        [$association] = $this->roster('Delivery failure', 1, self::EMAIL);
        $this->lookup($association);
        $this->sendCode();
        $job = Bus::dispatched(SendAccountMail::class)->sole();
        preg_match('/\b\d{6}\b/', $job->messageText, $match);
        $job->failed(new \RuntimeException('synthetic transport failure'));
        $this->verify($match[0])->assertSessionHasErrors(['activation' => 'Could not send the code. Try again.']);
        $this->sendCode()->assertSessionHasNoErrors();
        Bus::assertDispatchedTimes(SendAccountMail::class, 2);
    }

    public function test_database_worker_delivers_otp_before_activation(): void
    {
        config(['queue.default' => 'database']);
        [$association, $member] = $this->roster('Database worker', 1, self::EMAIL);
        $this->lookup($association);
        $this->sendCode()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('jobs', 1);
        Mail::assertNothingSent();
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1])->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 0);
        $this->verify($this->code(self::EMAIL))->assertRedirect(route('account.login'));
        $this->assertDatabaseHas('memberships', ['id' => $member, 'contact_email' => self::EMAIL]);
    }

    public function test_sync_transport_failure_returns_generic_error_and_allows_immediate_retry(): void
    {
        [$association] = $this->roster('Sync transport failure', 1, self::EMAIL);
        config(['app.debug' => false, 'mail.default' => 'log', 'queue.default' => 'sync']);
        $this->lookup($association);
        $this->sendCode()->assertSessionHasErrors(['activation' => 'Could not send the code. Try again.']);
        $this->get(route('account.signup'))->assertOk()->assertSee('Could not send the code. Try again.')
            ->assertDontSee('RuntimeException')->assertDontSee(self::EMAIL);

        config(['mail.default' => 'array']);
        $this->sendCode()->assertSessionHasNoErrors();
        $this->verify($this->code(self::EMAIL))->assertRedirect(route('account.login'));
    }

    public function test_archiving_the_association_after_send_prevents_activation(): void
    {
        [$association, $member] = $this->roster('Archived after send', 1, self::EMAIL);
        $this->lookup($association);
        $this->sendCode();
        DB::table('associations')->where('id', $association)->update(['archived_at' => now()]);
        $this->verify($this->code(self::EMAIL))->assertSessionHasErrors('activation');
        $this->assertDatabaseHas('memberships', ['id' => $member, 'user_id' => null]);
    }

    public function test_signed_in_legacy_claim_uses_a_one_time_link(): void
    {
        [$association, $member] = $this->roster('Legacy claim', 1, self::EMAIL);
        $owner = User::factory()->create(['email' => self::EMAIL, 'email_verified_at' => now()]);
        $this->actingAs($owner)->lookup($association, ['email' => self::EMAIL])->assertRedirect(route('account.signup'));
        $link = Mail::sent(AccountMessage::class)->sole()->link;
        $this->post($link)->assertRedirect(route('member.index'));
        $this->get($link)->assertNotFound();
        $this->assertDatabaseHas('memberships', ['id' => $member, 'user_id' => $owner->id]);
    }

    public function test_signed_in_legacy_claim_cannot_link_a_second_current_association(): void
    {
        [, $existing] = $this->roster('Existing membership', 1, self::EMAIL);
        [$association, $member] = $this->roster('Second association', 2, self::EMAIL);
        $owner = User::factory()->create(['email' => self::EMAIL, 'email_verified_at' => now()]);
        Membership::findOrFail($existing)->forceFill(['user_id' => $owner->id])->save();
        $this->actingAs($owner)->lookup($association, ['email' => self::EMAIL])->assertRedirect(route('account.signup'));
        $link = Mail::sent(AccountMessage::class)->sole()->link;
        $this->from($link)->post($link)->assertSessionHasErrors('claim');
        $this->assertDatabaseHas('memberships', ['id' => $member, 'user_id' => null]);
    }

    public function test_identity_migration_backfills_blank_optional_values_and_rolls_back_duplicates(): void
    {
        [$association, $member] = $this->roster('Activation migration rehearsal', 1, null);
        $migration = require database_path('migrations/2026_12_18_000004_add_roster_activation_identity.php');
        $migration->down();
        DB::table('memberships')->where('id', $member)->update(['contact_email' => '']);
        $duplicate = (array) DB::table('memberships')->where('id', $member)->sole();
        unset($duplicate['id']);
        $duplicateId = UuidRecord::insert(DB::table('memberships'), $duplicate);

        try {
            DB::transaction(fn () => $migration->up());
            $this->fail('Duplicate canonical identity survived the migration.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Resolve duplicate open roster identities before applying the activation migration.', $error->getMessage());
        }

        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('memberships', 'identity_key'));
        $this->assertDatabaseHas('memberships', ['id' => $member, 'contact_email' => '']);
        DB::table('memberships')->where('id', $duplicateId)->update(['birth_date' => null, 'contact_email' => null]);
        DB::transaction(fn () => $migration->up());
        $this->assertDatabaseHas('memberships', ['id' => $member, 'contact_email' => '', 'birth_date' => self::BIRTH]);
        $this->assertDatabaseHas('memberships', ['id' => $duplicateId, 'contact_email' => null, 'birth_date' => null]);
        $this->assertNotNull(DB::table('memberships')->where('id', $duplicateId)->value('identity_key'));
        $this->lookup($association)->assertRedirect(route('account.signup'));
        $this->assertSame($member, session('membership_activation.membership_id'));
    }

    public function test_concurrent_postgres_claims_link_the_roster_only_once(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires PostgreSQL row locking.');
        }

        [$association, $member] = $this->roster('Concurrent activation', 1, self::EMAIL);
        $this->lookup($association);
        $this->sendCode();
        $payload = base64_encode(json_encode([session('membership_activation'), $this->code(self::EMAIL)], JSON_THROW_ON_ERROR));
        $worker = <<<'PHP'
            require 'vendor/autoload.php';
            $test = new class('worker') extends \Tests\TestCase {};
            $app = $test->createApplication();
            [$activation, $code] = json_decode(base64_decode($argv[1]), true, flags: JSON_THROW_ON_ERROR);
            echo 'ready', PHP_EOL;
            try {
                echo $app->make(\App\Services\MembershipClaims::class)->verifyActivationCode($activation, $code);
            } catch (\Illuminate\Validation\ValidationException) {
                echo 'refused';
            }
            PHP;
        $connection = config('database.connections.pgsql');
        $environment = [
            'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
            'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => $connection['host'], 'DB_PORT' => (string) $connection['port'], 'DB_DATABASE' => $connection['database'],
            'DB_USERNAME' => $connection['username'], 'DB_PASSWORD' => $connection['password'], 'DB_SSLMODE' => $connection['sslmode'],
            'DB_TEST_DATABASE_NAME' => env('DB_TEST_DATABASE_NAME'), 'DB_TEST_HOST' => env('DB_TEST_HOST'),
        ];
        $workers = [
            new Process([PHP_BINARY, '-r', $worker, $payload], dirname(__DIR__, 2), $environment, timeout: 25),
            new Process([PHP_BINARY, '-r', $worker, $payload], dirname(__DIR__, 2), $environment, timeout: 25),
        ];

        try {
            DB::transaction(function () use ($workers, $member): void {
                DB::table('memberships')->where('id', $member)->lockForUpdate()->first();
                foreach ($workers as $process) {
                    $process->start();
                    $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'ready')));
                }
            });

            $outcomes = [];
            foreach ($workers as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput());
                $outcomes[] = trim(str_replace('ready', '', $process->getOutput()));
            }
            $this->assertEqualsCanonicalizing(['activated', 'refused'], $outcomes);
            $owner = User::query()->where('email', self::EMAIL)->sole();
            $this->assertDatabaseHas('memberships', ['id' => $member, 'user_id' => $owner->id]);
        } finally {
            foreach ($workers as $process) {
                $process->stop(1);
            }
            DB::table('membership_activations')->where('membership_id', $member)->delete();
            DB::table('memberships')->where('id', $member)->delete();
            DB::table('field_assignments')->where('association_id', $association)->delete();
            DB::table('associations')->where('id', $association)->delete();
            DB::table('users')->where('email', self::EMAIL)->delete();
            DB::table('users')->whereIn('id', [$this->admin->id, $this->officer->id])->delete();
        }
    }

    protected function connectionsToTransact(): array
    {
        return $this->name() === 'test_concurrent_postgres_claims_link_the_roster_only_once' && DB::getDriverName() === 'pgsql'
            ? [] : [config('database.default')];
    }

    private function pending(string $association, string $member): void
    {
        $this->lookup($association);
        $this->sendCode();
        Mail::assertNotSent(AccountMessage::class, fn (AccountMessage $message) => $message->hasTo(self::OLD));
        $newCode = $this->code(self::EMAIL);
        $this->verify($newCode)->assertRedirect(route('account.signup'));
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);
        $this->sendCode();
        $oldCode = $this->code(self::OLD);
        $this->verify($newCode)->assertSessionHasErrors('activation');
        $this->verify($oldCode)->assertRedirect(route('account.login'));
        $this->assertDatabaseHas('memberships', ['id' => $member, 'contact_email' => self::OLD]);
        $this->assertDatabaseHas('membership_activations', ['membership_id' => $member, 'pending_approval' => true]);
    }

    private function lookup(string $association, array $details = [])
    {
        return $this->from(route('account.signup'))->post(route('account.signup.store'), $details + [
            'association_id' => $association, 'first_name' => 'Jane', 'last_name' => 'Roe', 'birth_date' => self::BIRTH,
        ]);
    }

    private function sendCode()
    {
        return $this->from(route('account.signup'))->post(route('account.signup.code.send'), [
            'email' => self::EMAIL, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ]);
    }

    private function verify(string $code)
    {
        return $this->from(route('account.signup'))->post(route('account.signup.code.verify'), ['code' => $code]);
    }

    private function code(string $email): string
    {
        $message = Mail::sent(AccountMessage::class, fn (AccountMessage $message) => $message->hasTo($email))->last();
        $this->assertNotNull($message);
        $this->assertSame(1, preg_match('/\b\d{6}\b/', $message->messageText, $match));

        return $match[0];
    }

    private function roster(string $name, int $slot, ?string $email): array
    {
        $association = UuidRecord::insert(DB::table('associations'), [
            'name' => $name, 'barangay_id' => DB::table('barangays')->orderBy('id')->value('id'),
            'coverage_from' => $this->today, 'created_by' => $this->admin->id,
        ]);
        UuidFixtures::insert(DB::table('field_assignments'), [
            'association_id' => $association, 'field_officer_id' => $this->officer->id,
            'capacity_slot' => $slot, 'starts_on' => $this->today,
        ]);

        return [$association, UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $association, 'first_name' => 'Jane', 'last_name' => 'Roe',
            'joined_on' => $this->today, 'contact_email' => $email, 'birth_date' => self::BIRTH,
            'identity_key' => \App\Support\RosterIdentity::key(['first_name' => 'Jane', 'last_name' => 'Roe']),
        ])];
    }
}
