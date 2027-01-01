<?php

namespace Tests\Feature;

use App\Jobs\SendAccountMail;
use App\Mail\AccountMessage;
use App\Models\AccountStatus;
use App\Models\AssociationPosition;
use App\Models\Membership;
use App\Models\User;
use App\Support\RosterIdentity;
use App\Support\UuidRecord;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\MembershipEmailFixture;
use Tests\Support\RefreshAssocMapDatabase;
use Tests\Support\UuidFixtures;
use Tests\TestCase;

class MembershipAccountTest extends TestCase
{
    use RefreshAssocMapDatabase;

    private string $today;

    private User $admin;

    private User $officer;

    private array $geography;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        Http::preventStrayRequests();
        $region = DB::table('regions')->insertGetId(['name' => 'Activation Region', 'psgc_code' => '9900000000']);
        $province = DB::table('provinces')->insertGetId([
            'region_id' => $region, 'name' => 'Activation Province', 'psgc_code' => '9901000000',
        ]);
        $municipality = DB::table('municipalities')->insertGetId([
            'province_id' => $province, 'name' => 'Activation Municipality', 'psgc_code' => '9901001000',
        ]);
        $barangay = DB::table('barangays')->insertGetId([
            'municipality_id' => $municipality, 'name' => 'Activation Barangay', 'psgc_code' => '9901001001',
        ]);
        $this->geography = ['barangays' => $barangay, 'municipalities' => $municipality, 'provinces' => $province, 'regions' => $region];
        $this->admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->officer = User::factory()->create(['staff_role' => 'field_officer']);
        $this->today = now('Asia/Manila')->toDateString();
    }

    private const EMAIL = 'jane@example.test';

    private const OLD = 'old@example.test';

    private const PASSWORD = 'local-password-123';

    private const BIRTH = '1990-01-20';

    public static function activationPositions(): iterable
    {
        foreach (AssociationPosition::cases() as $position) {
            yield $position->value => [$position];
        }
    }

    #[DataProvider('activationPositions')]
    public function test_blank_email_requires_matching_fishr_and_verified_new_email_and_keeps_position(AssociationPosition $position): void
    {
        [$association, $member] = $this->roster('FishR activation', 1, null);
        DB::table('memberships')->where('id', $member)->update([
            'fishr_number' => 'FR-001234', 'association_role_id' => $position->id(),
        ]);
        $this->get(route('account.signup'))->assertSee('<select id="suffix"', false)->assertSee('Other suffix');
        $this->lookup($association);
        $this->get(route('account.signup'))->assertSee('Verify FishR number')->assertDontSee('FR-001234')->assertSee('Start over');
        $this->sendFishRCode()->assertSessionHasErrors('email');
        $this->post(route('account.signup.fishr'), ['activation_fishr' => 'wrong'])->assertSessionHasErrors('activation');
        $this->assertArrayNotHasKey('activation_fishr', session('_old_input', []));
        Mail::assertNothingSent();
        $this->post(route('account.signup.fishr'), ['activation_fishr' => ' fr-001234 '])->assertRedirect(route('account.signup'));
        $this->get(route('account.signup'))->assertSee('Your FishR number matches')->assertDontSee('FR-001234');
        $this->sendFishRCode()->assertRedirect(route('account.signup'));
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);
        $this->get(route('account.signup'))->assertSee('ja***@example.test');
        $this->verify($this->code(self::EMAIL))->assertRedirect(route('member.index'));
        $owner = User::where('email', self::EMAIL)->sole();
        $this->assertAuthenticatedAs($owner);
        $this->assertNotNull($owner->email_verified_at);
        foreach (AssociationPosition::OFFICER_CODES as $code) {
            $this->assertSame($position->value === $code, Gate::forUser($owner)->allows('act-as-association-officer', [$association, $code]));
        }
        $this->assertDatabaseHas('memberships', ['id' => $member, 'user_id' => $owner->id, 'contact_email' => self::EMAIL]);
        $this->assertDatabaseHas('membership_activations', ['membership_id' => $member, 'pending_approval' => false, 'code_hash' => null]);
    }

    public function test_fishr_limit_survives_restart_and_changed_registry_cannot_activate(): void
    {
        [$association, $member] = $this->roster('Restricted', 1, null);
        DB::table('memberships')->where('id', $member)->update(['fishr_number' => 'F-001']);
        $this->lookup($association);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('account.signup.fishr'), ['activation_fishr' => 'wrong'])->assertSessionHasErrors('activation');
        }
        $this->post(route('account.signup.restart'))->assertSessionMissing('membership_activation');
        $this->lookup($association);
        $this->post(route('account.signup.fishr'), ['activation_fishr' => 'F-001'])->assertTooManyRequests();
        $this->travel(16)->minutes();
        $this->post(route('account.signup.fishr'), ['activation_fishr' => 'F-001'])->assertSessionHas('membership_activation.fishr_proof');
        $this->sendFishRCode()->assertRedirect(route('account.signup'));
        DB::table('memberships')->where('id', $member)->update(['fishr_number' => 'F-002']);
        $this->verify($this->code(self::EMAIL))->assertSessionHasErrors('activation');
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);
    }

    public function test_fishr_proof_cannot_survive_restart_or_expiry_or_authorize_a_shared_destination(): void
    {
        [$association, $member] = $this->roster('No mailbox', 1, null);
        $this->roster('Other roster', 2, self::EMAIL, firstName: 'Anna');
        Membership::findOrFail($member)->forceFill(['fishr_number' => 'FR-12', 'suffix' => 'VII'])->save();
        $identity = ['suffix' => 'Other', 'other_suffix' => 'VII'];
        $this->lookup($association, $identity)->assertSessionHasNoErrors();
        $this->post(route('account.signup.fishr'), ['activation_fishr' => 'FR-12'])->assertSessionHasNoErrors();
        $this->sendFishRCode()->assertSessionHasErrors('activation');
        $this->post(route('account.signup.restart'))->assertSessionMissing('membership_activation');
        $this->lookup($association, $identity);
        $this->sendFishRCode()->assertSessionHasErrors('email');
        $this->post(route('account.signup.fishr'), ['activation_fishr' => 'FR-12'])->assertSessionHasNoErrors();
        $this->travel(61)->minutes();
        $this->sendFishRCode()->assertSessionHasErrors('activation')->assertSessionMissing('membership_activation');
        Mail::assertNothingSent();
    }

    public function test_shared_email_blocks_automatic_activation_even_after_send_and_allows_verified_review(): void
    {
        [$association, $member] = $this->roster('First', 1, self::OLD);
        $this->lookup($association);
        $this->sendCode();
        $code = $this->code(self::OLD);
        [, $other] = $this->roster('Second', 2, ' OLD@example.test ', firstName: 'Anna');
        $this->verify($code)->assertSessionHasErrors('activation');
        $this->assertDatabaseMissing('users', ['email' => self::OLD]);
        $this->lookup($association);
        $this->get(route('account.signup'))->assertSee('Request administrator review')->assertDontSee('Send email code');
        $this->sendCode()->assertSessionHasErrors('activation');
        $this->manual()->assertRedirect(route('account.login'));
        $this->assertDatabaseHas('membership_activations', ['membership_id' => $member, 'pending_approval' => true]);
        DB::table('memberships')->where('id', $other)->update(['contact_email' => self::EMAIL]);
        $this->actingAs($this->admin)->post(route('admin.claims.activations.approve', $member), $this->activationDecision($member))
            ->assertStatus(409);
        $this->assertDatabaseHas('memberships', ['id' => $member, 'contact_email' => self::OLD]);
        $this->assertDatabaseHas('membership_activations', ['membership_id' => $member, 'pending_approval' => true]);
    }

    public function test_fishr_cannot_override_an_existing_invalid_or_registered_address(): void
    {
        [$association, $member] = $this->roster('Existing mailbox', 1, 'invalid');
        DB::table('memberships')->where('id', $member)->update(['fishr_number' => 'F-001']);
        foreach (['invalid', $this->admin->email] as $email) {
            DB::table('memberships')->where('id', $member)->update(['contact_email' => $email]);
            $this->lookup($association);
            $this->post(route('account.signup.fishr'), ['activation_fishr' => 'F-001'])->assertSessionHasErrors('activation');
            $this->sendCode()->assertSessionHasErrors('activation');
        }
        Mail::assertNothingSent();
    }

    public function test_restart_invalidates_only_this_challenge_and_preserves_resend_delay(): void
    {
        [$association, $member] = $this->roster('Start over', 1, self::EMAIL);
        $this->lookup($association);
        $this->sendCode();
        $this->withSession(MembershipEmailFixture::replacement(self::OLD));
        $this->post(route('account.signup.restart'))->assertRedirect(route('account.signup'))
            ->assertSessionMissing('membership_activation')->assertSessionMissing('activation_email');
        $this->assertDatabaseHas('membership_activations', ['membership_id' => $member, 'code_hash' => null]);
        $this->lookup($association);
        $this->sendCode()->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->sendCode()->assertRedirect(route('account.signup'));
        $current = session('membership_activation');
        $this->withSession(['membership_activation' => ['request_id' => (string) Str::uuid()] + $current]);
        $this->post(route('account.signup.restart'));
        $this->assertNotNull(DB::table('membership_activations')->where('membership_id', $member)->value('code_hash'));
    }

    private function sendFishRCode()
    {
        return $this->from(route('account.signup'))->post(route('account.signup.code.send'), [
            'channel' => 'email', 'email' => self::EMAIL, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ]);
    }

    public function test_matching_mailbox_activates_and_signs_in_as_member(): void
    {
        [$association, $member] = $this->roster('Matching association', 1, ' JANE@example.test ');
        $this->lookup($association)->assertRedirect(route('account.signup'));
        $this->get(route('account.signup'))->assertOk()->assertSee('ja***@example.test')->assertDontSee(self::EMAIL);
        $this->sendCode()->assertRedirect(route('account.signup'));
        $code = $this->code(self::EMAIL);
        $this->verify($code)->assertRedirect(route('member.index'));
        $owner = User::query()->where('email', self::EMAIL)->sole();
        $this->assertSame(AccountStatus::Active, $owner->status);
        $this->assertDatabaseHas('memberships', ['id' => $member, 'user_id' => $owner->id, 'contact_email' => self::EMAIL]);
        $this->assertAuthenticatedAs($owner);
        $this->assertNotNull($owner->email_verified_at);
        $this->get(route('member.index'))->assertOk();
        $this->post('/logout');
        $this->verify($code)->assertSessionHasErrors('activation');
        $this->lookup($association)->assertSessionHasErrors('activation');
        $this->post(route('account.login.store'), ['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertRedirect(route('member.index'));
    }

    public function test_sms_is_rejected_and_email_activation_preserves_the_officer_role(): void
    {
        [$association, $member] = $this->roster('Email activation', 1, self::OLD, '0917 123 4567');
        DB::table('memberships')->where('id', $member)->update(['association_role_id' => AssociationPosition::Treasurer->id()]);
        Http::fake();
        $this->lookup($association);
        $this->get(route('account.signup'))->assertOk()->assertDontSee('SMS')->assertDontSee('+63917***4567')
            ->assertDontSee('0917 123 4567')->assertDontSee(self::OLD);
        $this->sendCode('sms')->assertSessionHasErrors('channel');
        $this->sendCode('sms', resend: true)->assertSessionHasErrors('channel');
        Http::assertNothingSent();
        $this->assertDatabaseMissing('membership_activations', ['membership_id' => $member]);
        $this->sendCode()->assertSessionHasNoErrors();
        $this->verify($this->code(self::OLD))->assertRedirect(route('member.index'));
        $owner = User::where('email', self::OLD)->sole();
        $this->assertNotNull($owner->email_verified_at);
        $this->assertNull($owner->verified_recovery_phone);
        $this->assertTrue(Gate::forUser($owner)->allows('act-as-association-officer', [$association, AssociationPosition::Treasurer->value]));
        $this->assertFalse(Gate::forUser($owner)->allows('act-as-association-officer', [$association, AssociationPosition::President->value]));
        $this->assertDatabaseHas('memberships', ['id' => $member, 'contact_email' => self::OLD, 'user_id' => $owner->id]);
    }

    public function test_phone_only_members_can_request_review_but_cannot_request_a_code(): void
    {
        [$association, $member] = $this->roster('Phone only', 1, null, '+63 (917) 123-4567');
        Http::fake();
        $this->lookup($association);
        $this->get(route('account.signup'))->assertOk()->assertDontSee('SMS')->assertDontSee('Send email code');
        $this->sendCode()->assertSessionHasErrors('activation');
        $this->manual()->assertRedirect(route('account.login'));
        $this->assertDatabaseHas('membership_activations', ['membership_id' => $member, 'stage' => 'manual', 'pending_approval' => true]);
        Http::assertNothingSent();
    }

    public function test_manual_approval_when_neither_roster_channel_is_available(): void
    {
        $queue = 'manual-approval-'.Str::uuid();
        config(['queue.default' => 'database', 'queue.connections.database.queue' => $queue]);
        [$association, $member] = $this->roster('Approval', 1, null, '032 123 4567');
        $this->lookup($association);
        $this->get(route('account.signup'))->assertOk()->assertSee('None on file')->assertDontSee('032 123 4567');
        $this->sendCode('sms')->assertSessionHasErrors('channel');
        $this->manual()->assertRedirect(route('account.login'));
        $this->get(route('account.login'))->assertOk()
            ->assertSee('Check the email address you entered for a notification when your account is approved.');
        $this->assertDatabaseMissing('jobs', ['queue' => $queue]);
        Mail::assertNothingSent();
        Http::assertNothingSent();
        $owner = User::query()->where('email', self::EMAIL)->sole();
        $this->assertSame(AccountStatus::Invited, $owner->status);
        $this->assertDatabaseHas('membership_activations', ['membership_id' => $member, 'pending_approval' => true]);
        $this->assertDatabaseHas('memberships', ['id' => $member, 'contact_email' => null, 'user_id' => $owner->id]);
        $this->post(route('account.login.store'), ['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertSessionHasErrors();
        $this->assertGuest();
        $this->lookup($association)->assertSessionHasErrors('activation');
        $this->actingAs($this->officer)->post(route('admin.claims.activations.approve', $member), $this->activationDecision($member))->assertForbidden();
        $this->post(route('admin.claims.activations.reject', $member), $this->activationDecision($member))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.claims.index', ['state' => 'needs-review']))
            ->assertOk()->assertSee('Association Account Requests')->assertSee('Account Activation')->assertSee('Approve Sign-up');
        $this->getJson(route('admin.navigation-badges'))->assertOk()->assertExactJson(['claims' => 1]);
        $this->get('/admin')->assertOk()
            ->assertViewHas('attention', fn ($attention) => $attention['claims'] === 1)
            ->assertSee('Review needed')->assertDontSee('All clear');
        $this->post(route('admin.claims.activations.approve', $member), $this->activationDecision($member))->assertRedirect(route('admin.claims.index'));
        $this->getJson(route('admin.navigation-badges'))->assertOk()->assertExactJson(['claims' => 0]);
        $dashboard = $this->get('/admin')->assertOk()
            ->assertViewHas('attention', fn ($attention) => $attention['claims'] === 0);
        $this->assertMatchesRegularExpression('/data-account-request-count\s*>0<\/strong>/', $dashboard->getContent());
        $attention = $dashboard->viewData('attention');
        $dashboard->assertSee($attention['issues'] + $attention['invitations'] > 0 ? 'Review needed' : 'All clear');
        $this->assertDatabaseHas('memberships', ['id' => $member, 'contact_email' => self::EMAIL, 'user_id' => $owner->id]);
        $this->assertSame(AccountStatus::Active, $owner->fresh()->status);
        $this->assertNull($owner->fresh()->email_verified_at);
        $this->post(route('admin.claims.activations.approve', $member), $this->activationDecision($member))->assertNotFound();
        $this->assertSame(1, DB::table('jobs')->where('queue', $queue)->count());
        Mail::assertNothingSent();
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => $queue, '--once' => true, '--tries' => 1])->assertExitCode(0);
        $this->assertDatabaseMissing('jobs', ['queue' => $queue]);
        $mail = Mail::sent(AccountMessage::class)->sole();
        $this->assertTrue($mail->hasTo(self::EMAIL));
        $this->assertSame('Your AssocMap account has been approved', $mail->heading);
        $this->assertSame(route('account.login'), $mail->link);
        $this->assertSame('Sign in', $mail->buttonLabel);
        $this->post('/logout');
        $this->post(route('account.login.store'), ['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertRedirect(route('member.index'));
    }

    public function test_rejected_sms_request_cannot_replace_a_valid_email_challenge(): void
    {
        [$association] = $this->roster('Email challenge', 1, self::OLD, '09171234567');
        Http::fake();
        $this->lookup($association);
        $this->sendCode();
        $emailCode = $this->code(self::OLD);
        $this->travel(61)->seconds();
        $this->sendCode('sms')->assertSessionHasErrors('channel');
        $this->verify($emailCode)->assertRedirect(route('member.index'));
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);
        Http::assertNothingSent();
    }

    public function test_existing_dual_mailbox_pending_activation_can_still_be_approved(): void
    {
        [, $member] = $this->roster('Legacy pending sign-up', 1, self::OLD);
        $owner = User::factory()->create([
            'email' => self::EMAIL, 'status' => AccountStatus::Invited, 'email_verified_at' => now(),
        ]);
        DB::table('memberships')->where('id', $member)->update(['user_id' => $owner->id]);
        DB::table('membership_activations')->insert([
            'membership_id' => $member, 'user_id' => $owner->id, 'stage' => 'roster',
            'request_id' => (string) Str::uuid7(), 'pending_approval' => true,
            'sent_at' => now(), 'expires_at' => now(), 'roster_email_before_approval' => self::OLD,
        ]);

        $underageBirthDate = now('Asia/Manila')->subYearsNoOverflow(17)->toDateString();
        DB::table('memberships')->where('id', $member)->update(['birth_date' => $underageBirthDate]);
        $this->actingAs($this->admin)->post(route('admin.claims.activations.approve', $member), $this->activationDecision($member))
            ->assertSessionHasErrors('birth_date');
        $this->assertSame(AccountStatus::Invited, $owner->fresh()->status);

        DB::table('memberships')->where('id', $member)->update(['birth_date' => self::BIRTH]);
        $this->actingAs($this->admin)->post(route('admin.claims.activations.approve', $member), $this->activationDecision($member))
            ->assertRedirect(route('admin.claims.index'));
        $this->assertSame(AccountStatus::Active, $owner->fresh()->status);
        $this->assertDatabaseHas('memberships', ['id' => $member, 'user_id' => $owner->id, 'contact_email' => self::EMAIL]);
    }

    public function test_activation_opens_on_the_eighteenth_birthday_in_manila(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 00:15:00', 'Asia/Manila'));
        $this->today = '2026-12-20';
        [$association, $member] = $this->roster('Age cutoff', 1, self::EMAIL);
        DB::table('memberships')->where('id', $member)->update(['birth_date' => '2008-12-21']);

        $this->get(route('account.signup'))->assertOk()->assertSee('max="2008-12-20"', false);
        $this->lookup($association, ['birth_date' => '2008-12-21'])
            ->assertSessionHasErrors(['birth_date' => 'You must be at least 18 years old to activate an account.'])
            ->assertSessionMissing('membership_activation');
        Mail::assertNothingSent();

        $this->travel(1)->day();
        $this->get(route('account.signup'))->assertOk()->assertSee('max="2008-12-21"', false);
        $this->lookup($association, ['birth_date' => '2008-12-21'])
            ->assertRedirect(route('account.signup'))->assertSessionHasNoErrors()
            ->assertSessionHas('membership_activation.membership_id', $member);
    }

    public function test_admin_rejection_releases_the_roster_and_signup_email(): void
    {
        [$association, $member] = $this->roster('Rejection', 1, self::OLD);
        $this->lookup($association);
        $this->manual()->assertSessionHasErrors('activation');
        $this->manual(unavailable: true)->assertRedirect(route('account.login'));
        $owner = User::query()->where('email', self::EMAIL)->sole();
        $this->actingAs($this->admin)->post(route('admin.claims.activations.reject', $member), $this->activationDecision($member))->assertRedirect(route('admin.claims.index'));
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
            'identity_key' => RosterIdentity::key(['first_name' => 'Jos?', 'middle_name' => 'De la', 'last_name' => 'Roe', 'suffix' => 'Sr.']),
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
        [$association, $member] = $this->roster('Changed roster', 1, self::EMAIL);
        $this->lookup($association);
        $this->sendCode();
        $code = $this->code(self::EMAIL);
        DB::table('memberships')->where('id', $member)->update(['contact_email' => self::OLD]);
        $this->verify($code)->assertSessionHasErrors('activation');
        $this->assertDatabaseHas('memberships', ['id' => $member, 'contact_email' => self::OLD, 'user_id' => null]);
        DB::table('memberships')->where('id', $member)->update(['ended_on' => now('Asia/Manila')->addDay()->toDateString()]);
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

    public function test_email_codes_are_limited_even_when_the_resend_cooldown_has_passed(): void
    {
        [$association] = $this->roster('Email limits', 1, self::EMAIL);
        $this->lookup($association);
        $this->sendCode()->assertSessionHasNoErrors();
        for ($index = 0; $index < 4; $index++) {
            $this->travel(61)->seconds();
            $this->sendCode(resend: true)->assertSessionHasNoErrors();
        }
        $this->travel(61)->seconds();
        $this->sendCode(resend: true)->assertStatus(429);
        Mail::assertSentCount(5);
    }

    public function test_roster_phone_change_after_send_still_prevents_activation(): void
    {
        [$association, $member] = $this->roster('Phone changed', 1, self::OLD, '09171234567');
        $this->lookup($association);
        $this->sendCode()->assertSessionHasNoErrors();
        DB::table('memberships')->where('id', $member)->update(['contact_number' => '09171234568']);
        $this->verify($this->code(self::OLD))->assertSessionHasErrors('activation');
        $this->assertDatabaseHas('memberships', ['id' => $member, 'contact_email' => self::OLD, 'user_id' => null]);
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
        $queue = 'activation-'.Str::uuid();
        config(['queue.default' => 'database', 'queue.connections.database.queue' => $queue]);
        [$association, $member] = $this->roster('Database worker', 1, self::EMAIL);
        $this->lookup($association);
        $this->sendCode()->assertSessionHasNoErrors();
        $payload = DB::table('jobs')->where('queue', $queue)->sole()->payload;
        $this->assertFalse(str_contains($payload, self::EMAIL) || str_contains($payload, 'Your AssocMap verification code'));
        Mail::assertNothingSent();
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => $queue, '--once' => true, '--tries' => 1])->assertExitCode(0);
        $this->assertDatabaseMissing('jobs', ['queue' => $queue]);
        $this->verify($this->code(self::EMAIL))->assertRedirect(route('member.index'));
        $this->assertDatabaseHas('memberships', ['id' => $member, 'contact_email' => self::EMAIL]);
    }

    public function test_database_worker_exhaustion_invalidates_only_the_failed_challenge(): void
    {
        $queue = 'failed-activation-'.Str::uuid();
        config(['queue.default' => 'database', 'queue.connections.database.queue' => $queue, 'mail.default' => 'log']);
        [$association, $member] = $this->roster('Undeliverable', 1, self::EMAIL);
        $this->lookup($association);
        $this->sendCode()->assertSessionHasNoErrors();
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->artisan('queue:work', ['connection' => 'database', '--queue' => $queue, '--once' => true])->assertSuccessful();
        }
        Mail::assertNothingSent();
        $this->assertDatabaseMissing('jobs', ['queue' => $queue]);
        $this->assertDatabaseHas('failed_jobs', ['queue' => $queue]);
        $this->assertNotNull(DB::table('membership_activations')->where('membership_id', $member)->value('delivery_failed_at'));
        $this->get(route('account.signup'))->assertSee('Could not send the code. Try again.')->assertDontSee(self::EMAIL);
        config(['mail.default' => 'array']);
        $this->sendCode(resend: true)->assertSessionHasNoErrors();
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => $queue, '--once' => true])->assertSuccessful();
        $this->verify($this->code(self::EMAIL))->assertRedirect(route('member.index'));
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
        $this->verify($this->code(self::EMAIL))->assertRedirect(route('member.index'));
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

    public function test_only_the_requesting_account_can_use_the_latest_unexpired_claim(): void
    {
        [$association, $member] = $this->roster('Confirmation', 1, self::EMAIL);
        $owner = User::factory()->create(['email' => self::EMAIL]);
        $this->actingAs($owner)->lookup($association, ['email' => self::EMAIL]);
        $first = Mail::sent(AccountMessage::class)->sole()->link;
        $this->lookup($association, ['email' => self::EMAIL]);
        $second = Mail::sent(AccountMessage::class)->last()->link;
        $this->post($first)->assertNotFound();
        $this->actingAs($this->officer)->post($second)->assertForbidden();
        $this->actingAs(User::factory()->create())->post($second)->assertForbidden();
        $this->actingAs($owner)->travel(1439)->minutes();
        $this->get($second)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->travel(1)->minute();
        $this->get($second)->assertNotFound();
        $this->post($second)->assertNotFound();
        $this->assertDatabaseHas('memberships', ['id' => $member, 'user_id' => null]);
    }

    public function test_a_replaced_email_code_cannot_activate_or_invalidate_the_new_challenge(): void
    {
        [$association] = $this->roster('Replacement', 1, self::EMAIL);
        $this->lookup($association);
        Bus::fake([SendAccountMail::class]);
        $this->sendCode()->assertSessionHasNoErrors();
        $first = Bus::dispatched(SendAccountMail::class)->sole();
        $this->travel(61)->seconds();
        $this->sendCode(resend: true)->assertSessionHasNoErrors();
        $second = Bus::dispatched(SendAccountMail::class)->last();
        $first->handle();
        Mail::assertNothingSent();
        $first->failed(new \RuntimeException('Delayed failure'));
        preg_match('/\b\d{6}\b/', $first->messageText, $match);
        $this->verify($match[0])->assertSessionHasErrors('activation');
        $this->assertGuest();
        $second->handle();
        $this->verify($this->code(self::EMAIL))->assertRedirect(route('member.index'));
    }

    public function test_signed_in_legacy_claim_cannot_link_a_second_current_association(): void
    {
        [$association, $member] = $this->roster('Second association', 2, self::EMAIL);
        $owner = User::factory()->create(['email' => self::EMAIL, 'email_verified_at' => now()]);
        $this->actingAs($owner)->lookup($association, ['email' => self::EMAIL])->assertRedirect(route('account.signup'));
        $link = Mail::sent(AccountMessage::class)->sole()->link;
        [, $existing] = $this->roster('Existing membership', 1, self::EMAIL, firstName: 'Other');
        Membership::findOrFail($existing)->forceFill(['user_id' => $owner->id])->save();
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

        $this->assertFalse(Schema::hasColumn('memberships', 'identity_key'));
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

        [$association, $member] = DB::transaction(fn () => $this->roster('Concurrent activation', 1, self::EMAIL));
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
                $app->make(\App\Services\MembershipClaims::class)->verifyActivationCode($activation, $code);
                echo 'activated';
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
            DB::transaction(function () use ($association, $member): void {
                DB::table('membership_activations')->where('membership_id', $member)->delete();
                DB::table('memberships')->where('id', $member)->delete();
                DB::table('field_assignments')->where('association_id', $association)->delete();
                DB::table('associations')->where('id', $association)->delete();
                DB::table('users')->where('email', self::EMAIL)->delete();
                DB::table('users')->whereIn('id', [$this->admin->id, $this->officer->id])->delete();
                foreach ($this->geography as $table => $id) {
                    DB::table($table)->where('id', $id)->delete();
                }
            });
        }
    }

    protected function connectionsToTransact(): array
    {
        return $this->name() === 'test_concurrent_postgres_claims_link_the_roster_only_once' && DB::getDriverName() === 'pgsql'
            ? [] : [config('database.default')];
    }

    private function activationDecision(string $member): array
    {
        return ['request_id' => DB::table('membership_activations')->where('membership_id', $member)->value('request_id')];
    }

    private function manual(bool $unavailable = false)
    {
        $this->withSession(MembershipEmailFixture::replacement(self::EMAIL));

        return $this->from(route('account.signup'))->post(route('account.signup.manual'), [
            'email' => self::EMAIL, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ] + ($unavailable ? ['contacts_unavailable' => '1'] : []));
    }

    private function lookup(string $association, array $details = [])
    {
        return $this->from(route('account.signup'))->post(route('account.signup.store'), $details + [
            'association_id' => $association, 'first_name' => 'Jane', 'last_name' => 'Roe', 'birth_date' => self::BIRTH,
        ]);
    }

    private function sendCode(string $channel = 'email', bool $resend = false)
    {
        return $this->from(route('account.signup'))->post(route('account.signup.code.send'), ['channel' => $channel] + ($resend ? [] : [
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ] + ($channel === 'sms' ? ['email' => self::EMAIL] : [])));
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

    private function roster(string $name, int $slot, ?string $email, ?string $phone = null, string $firstName = 'Jane'): array
    {
        $association = UuidRecord::insert(DB::table('associations'), [
            'name' => $name, 'barangay_id' => $this->geography['barangays'],
            'coverage_from' => $this->today, 'created_by' => $this->admin->id,
        ]);
        UuidFixtures::insert(DB::table('field_assignments'), [
            'association_id' => $association, 'field_officer_id' => $this->officer->id,
            'capacity_slot' => $slot, 'starts_on' => $this->today,
        ]);

        return [$association, UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $association, 'first_name' => $firstName, 'last_name' => 'Roe',
            'joined_on' => $this->today, 'contact_email' => $email, 'contact_number' => $phone, 'birth_date' => self::BIRTH,
            'identity_key' => RosterIdentity::key(['first_name' => $firstName, 'last_name' => 'Roe']),
        ])];
    }
}
