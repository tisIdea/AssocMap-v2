<?php

namespace Tests\Feature;

use App\Mail\AccountMessage;
use App\Models\User;
use App\Support\UuidRecord;
use Database\Seeders\CebuBarangaySeeder;
use Database\Seeders\CebuGeographySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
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

    public function test_single_matching_roster_email_receives_one_time_claim_link_without_admin_review(): void
    {
        [$association, $member] = $this->roster('Matching association', 1, 'jane@example.test');
        $this->submit($association);
        Mail::assertSent(AccountMessage::class);
        $link = Mail::sent(AccountMessage::class)->last()->link;
        $this->get($link)->assertOk();
        $this->post($link, ['password' => 'local-password-123', 'password_confirmation' => 'local-password-123'])
            ->assertRedirect(route('account.login'));
        $this->get($link)->assertNotFound()->assertSee('Request a new verification link');
        $this->assertNotNull(DB::table('memberships')->where('id', $member)->value('user_id'));
    }

    public function test_requesting_another_link_invalidates_the_previous_one_and_rechecks_roster_email(): void
    {
        [$association, $member] = $this->roster('Matching association', 1, 'jane@example.test');
        $this->submit($association);
        $firstLink = Mail::sent(AccountMessage::class)->last()->link;
        $this->submit($association);
        $secondLink = Mail::sent(AccountMessage::class)->last()->link;
        $this->assertNotSame($firstLink, $secondLink);
        $this->get($firstLink)->assertNotFound();
        DB::table('memberships')->where('id', $member)->update(['contact_email' => 'changed@example.test']);
        $this->from($secondLink)->post($secondLink, ['password' => 'local-password-123', 'password_confirmation' => 'local-password-123'])
            ->assertSessionHasErrors('claim');
        $this->assertDatabaseHas('memberships', ['id' => $member, 'user_id' => null]);
    }

    public function test_approved_mailbox_claim_reuses_one_account_and_permissions_stay_with_the_association(): void
    {
        [$first, $firstMember] = $this->roster('First association', 1, 'jane@example.test');
        [$second, $secondMember] = $this->roster('Second association', 2, 'jane@example.test');
        $this->get(route('account.login'))->assertOk()->assertSee(route('account.signup'));
        $this->get(route('account.signup'))->assertOk();
        $this->submit($first);
        $firstLink = Mail::sent(AccountMessage::class)->last()->link;
        $this->post('/logout');
        $this->get($firstLink)->assertOk();
        $this->post($firstLink, [
            'password' => 'local-password-123', 'password_confirmation' => 'local-password-123',
        ])->assertRedirect(route('account.login'));
        $this->get($firstLink)->assertNotFound();
        $owner = User::query()->where('email', 'jane@example.test')->sole();
        $this->assertNotNull($owner->email_verified_at);
        $this->post(route('account.login.store'), ['email' => $owner->email, 'password' => 'local-password-123'])->assertRedirect(route('member.index'));
        $this->get(route('member.associations.show', $second))->assertNotFound();

        $this->submit($second);
        $secondLink = Mail::sent(AccountMessage::class)->last()->link;
        $this->post('/logout');
        $this->get($secondLink)->assertOk()->assertSee('Sign in to your existing account');
        $this->actingAs($owner)->post($secondLink)->assertRedirect(route('member.index'));
        $this->assertDatabaseCount('users', 3);
        $this->assertSame(2, DB::table('memberships')->where('user_id', $owner->id)->count());
        $this->get(route('member.associations.show', $second))->assertOk()->assertSee('Second association');

        foreach (['president', 'vice_president'] as $position) {
            UuidFixtures::insert(DB::table('officer_terms'), [
                'association_id' => $first, 'membership_id' => $firstMember, 'position' => $position,
                'starts_on' => $this->today, 'appointed_by' => $this->admin->id,
            ]);
        }
        $gate = Gate::forUser($owner);
        $this->assertTrue($gate->allows('act-as-association-officer', [$first, 'president']));
        $this->assertFalse($gate->allows('act-as-association-officer', [$second, 'president']));
        $this->assertTrue($gate->allows('act-as-association-officer', [$first, 'vice_president']));
        $this->assertFalse($gate->allows('act-as-association-officer', [$second, 'vice_president']));
        $this->get(route('member.associations.show', $first))->assertSee('Vice President');
    }

    public function test_generic_responses_and_expired_claims_do_not_link_memberships(): void
    {
        [$first, $member] = $this->roster('First association', 1, 'different@example.test');
        [$second] = $this->roster('Second association', 2, 'jane@example.test');
        $this->submit($first, 'Unknown Applicant');
        $generic = session('status');
        $this->assertDatabaseCount('membership_claims', 0);
        $this->submit($first);
        $this->assertSame($generic, session('status'));
        $this->assertDatabaseCount('membership_claims', 0);
        UuidFixtures::insert(DB::table('memberships'), ['association_id' => $second, 'first_name' => 'Jane', 'last_name' => 'Roe', 'joined_on' => $this->today]);
        $this->submit($second);
        $this->assertDatabaseCount('membership_claims', 0);
        Mail::assertNothingSent();
        DB::table('memberships')->where('id', $member)->update(['contact_email' => 'jane@example.test']);
        $this->submit($first);
        $link = Mail::sent(AccountMessage::class)->last()->link;
        $this->travel(25)->hours();
        $this->get($link)->assertNotFound();
        $this->assertDatabaseHas('memberships', ['id' => $member, 'user_id' => null]);
    }

    public function test_a_linked_registry_identity_cannot_create_another_account_with_a_different_email(): void
    {
        [$first, $firstMember] = $this->roster('First association', 1, 'existing@example.test');
        [$second, $secondMember] = $this->roster('Second association', 2, 'jane@example.test');
        $existing = User::factory()->create(['email' => 'existing@example.test']);
        DB::table('memberships')->whereIn('id', [$firstMember, $secondMember])->update(['fishr_number' => 'FISHR-123']);
        DB::table('memberships')->where('id', $firstMember)->update(['user_id' => $existing->id]);

        $this->submit($second);
        $link = $this->approve($second, $secondMember);
        $this->post('/logout');
        $this->from($link)->post($link, [
            'password' => 'local-password-123', 'password_confirmation' => 'local-password-123',
        ])->assertSessionHasErrors('claim');
        $this->assertDatabaseMissing('users', ['email' => 'jane@example.test']);
        $this->assertDatabaseHas('memberships', ['id' => $secondMember, 'user_id' => null]);
    }

    private function submit(string $association, string $name = 'Jane Roe'): void
    {
        $this->post(route('account.signup.store'), ['association_id' => $association, 'full_name' => $name, 'email' => 'jane@example.test'])
            ->assertRedirect(route('account.signup'));
    }

    private function approve(string $association, string $member): string
    {
        $claim = DB::table('membership_claims')->where('association_id', $association)->sole();
        $this->actingAs($this->admin)->get(route('admin.claims.review', $claim->id))->assertOk();
        $this->post(route('admin.claims.approve', $claim->id), ['membership_id' => $member, 'email' => 'jane@example.test'])
            ->assertRedirect(route('admin.claims.index'));

        return Mail::sent(AccountMessage::class)->last()->link;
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
            'joined_on' => $this->today, 'contact_email' => $email,
        ])];
    }
}
