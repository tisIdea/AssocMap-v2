<?php

namespace Tests\ProjectPhase2A;

use App\Mail\AccountMessage;
use App\Models\AccountStatus;
use App\Models\Association;
use App\Models\User;
use App\Services\AdminNavigationBadges;
use App\Services\MembershipClaims;
use App\Support\UuidRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

trait AccountReviewScenarios
{
    private function reviewClaim(array $attributes = []): string
    {
        return UuidRecord::insert(DB::table('membership_claims'), $attributes + [
            'first_name' => 'Pending', 'last_name' => 'Reviewer', 'association_id' => $this->association->id,
            'email' => Str::uuid().'@example.test', 'review_reason' => 'Roster email differs', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function reviewSignup(string $first): array
    {
        $member = $this->membershipRecord($this->association, ['first_name' => $first, 'last_name' => 'Dela Cruz']);
        $data = $this->activationFixture($member, 'manual', strtolower($first).'@example.test');
        app(MembershipClaims::class)->requestManualActivation($data, false);

        return [$member->refresh(), ['request_id' => $data['request_id']]];
    }

    public function test_account_review_queue_scope_filters_pagination_and_badges(): void
    {
        $initial = app(AdminNavigationBadges::class)->counts()['claims'];
        [$member] = $this->reviewSignup('Marina');
        $hidden = [
            $this->reviewClaim(['email' => 'MARINA@example.test']),
            $this->reviewClaim(['requested_by' => $member->user_id]),
            $this->reviewClaim(['review_reason' => 'Automatic roster match']),
            $this->reviewClaim(['approved_by' => $this->admin->id]),
            $this->reviewClaim(['completed_at' => now()]),
        ];
        $other = new Association;
        $other->forceFill(['name' => 'Archived requests', 'coverage_from' => $this->today, 'archived_at' => now(),
            'created_by' => $this->admin->id, 'barangay_id' => $this->barangay->id])->save();
        $hidden[] = $this->reviewClaim(['association_id' => $other->id]);
        for ($i = 0; $i < 11; $i++) {
            $this->reviewClaim(['first_name' => 'Sample '.$i]);
        }
        $this->actingAs($this->admin)->getJson(route('admin.navigation-badges'))->assertExactJson(['claims' => $initial + 12]);
        $filters = ['association' => $this->association->id];
        $this->get(route('admin.claims.index', $filters + ['state' => 'awaiting-confirmation']))->assertOk()->assertViewHas('pending', $initial + 12)
            ->assertViewHas('requests', fn ($rows) => $rows->total() === 12 && $rows->count() === 10)->assertSee('Marina Dela Cruz')->assertSee('page=2');
        $this->get(route('admin.claims.index', $filters + ['q' => 'sAmPle', 'type' => 'claim', 'page' => 2]))->assertOk()
            ->assertViewHas('requests', fn ($rows) => $rows->total() === 11 && $rows->count() === 1)->assertDontSee('Marina Dela Cruz');
        $this->get(route('admin.claims.index', $filters + ['type' => 'activation']))->assertViewHas('requests', fn ($rows) => $rows->total() === 1);
        $this->get(route('admin.claims.index', ['q' => 'NoSuchSyntheticName']))->assertSee('No matching requests');
        $this->get(route('admin.claims.index', ['q' => '%'] + $filters))->assertSee('No matching requests');
        foreach ($hidden as $id) {
            $this->get(route('admin.claims.review', $id))->assertNotFound();
            $this->post(route('admin.claims.approve', $id), ['email' => 'member@example.test', 'membership_id' => $member->id])->assertNotFound();
        }
    }

    public function test_account_review_activation_decisions_stale_replacement_and_preservation(): void
    {
        Mail::fake();
        $this->actingAs($this->admin);
        $before = app(AdminNavigationBadges::class)->counts()['claims'];
        foreach (['approve' => 'Amelia', 'reject' => 'Lina'] as $action => $first) {
            [$member,$data] = $this->reviewSignup($first);
            $owner = User::findOrFail($member->user_id);
            $route = route('admin.claims.activations.'.$action, ['membership' => $member->id, 'type' => 'activation']);
            $this->get(route('admin.claims.index', ['q' => $first]))->assertOk()->assertSee($owner->email)->assertDontSee($owner->password);
            $this->post($route, ['request_id' => Str::uuid()->toString()])->assertConflict();
            $this->post($route, $data)->assertRedirect(route('admin.claims.index', ['type' => 'activation']))->assertSessionHas('status');
            $this->post($route, $data)->assertNotFound()->assertSee('already processed');
            $approved = $action === 'approve';
            self::assertSame($approved ? AccountStatus::Active : AccountStatus::Suspended, $owner->fresh()->status);
            self::assertSame($approved ? $owner->id : null, $member->fresh()->user_id);
            self::assertNull($member->fresh()->ended_on);
            self::assertSame(! $approved, $owner->fresh()->activation_rejected_at !== null);
            $this->getJson(route('admin.navigation-badges'))->assertExactJson(['claims' => $before]);
            if ($before === 0) {
                $this->get(route('admin.claims.index'))->assertSee('No pending account requests.')->assertSee('Link an Existing Account');
            }
        }
        Mail::assertSent(AccountMessage::class, 1);
    }

    public function test_account_review_claim_requires_eligible_selection_and_mailbox_confirmation(): void
    {
        Mail::fake();
        $member = $this->membershipRecord($this->association);
        $owner = User::factory()->create();
        $id = $this->reviewClaim(['first_name' => $member->first_name, 'last_name' => $member->last_name, 'email' => $owner->email, 'requested_by' => $owner->id]);
        $review = route('admin.claims.review', $id);
        $approve = route('admin.claims.approve', $id);
        $data = ['membership_id' => $member->id, 'email' => $owner->email];
        $this->getJson($review)->assertUnauthorized();
        $this->postJson($approve, $data)->assertUnauthorized();
        $this->actingAs($this->fo)->get($review)->assertForbidden();
        $this->post($approve, $data)->assertForbidden();
        $this->actingAs($this->admin)->get($review)->assertOk()->assertSee($owner->email)->assertSee($member->id);
        $this->postJson($approve, ['email' => 'wrong@example.test'] + $data)->assertJsonValidationErrors('email');
        $this->postJson($approve, ['membership_id' => (string) Str::uuid()] + $data)->assertJsonValidationErrors('membership_id');
        $this->post($approve, $data)->assertRedirect(route('admin.claims.index'))->assertSessionHas('status');
        $this->get($review)->assertNotFound();
        $this->post($approve, $data)->assertNotFound();
        self::assertNull($member->fresh()->user_id);
        $mail = Mail::sent(AccountMessage::class)->sole();
        $this->assertDatabaseHas('membership_claims', ['id' => $id, 'approved_by' => $this->admin->id, 'completed_at' => null]);
        app(MembershipClaims::class)->complete(basename(parse_url($mail->link, PHP_URL_PATH)), $owner);
        self::assertSame($owner->id, $member->fresh()->user_id);
    }

    public function test_account_review_legacy_masking_automatic_exclusion_and_admin_scope(): void
    {
        $first = 'Mira'.Str::random(8);
        [$member,$data] = $this->reviewSignup($first);
        $owner = User::findOrFail($member->user_id);
        $owner->forceFill(['email_verified_at' => now()])->save();
        DB::table('membership_activations')->where('membership_id', $member->id)->update(['stage' => 'roster']);
        $url = route('admin.claims.index', ['q' => $first.' Dela Cruz']);
        $post = route('admin.claims.activations.reject', $member->id);
        $this->getJson($url)->assertUnauthorized();
        $this->postJson($post, $data)->assertUnauthorized();
        $this->actingAs($this->fo)->get($url)->assertForbidden();
        $this->postJson($post, $data)->assertForbidden();
        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('m***@***')->assertDontSee($owner->email);
        $this->postJson($post, [])->assertJsonValidationErrors('request_id');
        $owner->forceFill(['status' => AccountStatus::Active])->save();
        $this->get($url)->assertViewHas('requests', fn ($rows) => $rows->isEmpty());
        $this->post($post, $data)->assertNotFound();
        self::assertSame($owner->id, $member->fresh()->user_id);
    }

    public function test_account_review_no_match_stale_roster_and_invalid_routes(): void
    {
        Mail::fake();
        $member = $this->membershipRecord($this->association);
        $id = $this->reviewClaim(['first_name' => $member->first_name, 'last_name' => $member->last_name, 'email' => 'review@example.test']);
        $this->actingAs($this->admin)->get(route('admin.claims.review', $id))->assertSee($member->id);
        $member->forceFill(['user_id' => User::factory()->create()->id])->save();
        $this->get(route('admin.claims.review', $id))->assertSee('No eligible')->assertDontSee('Approve and Send Verification');
        $this->postJson(route('admin.claims.approve', $id), ['membership_id' => $member->id, 'email' => 'review@example.test'])->assertJsonValidationErrors('membership_id');
        $this->get('/admin/membership-claims/invalid')->assertNotFound();
        $this->getJson('/admin/membership-claims?association=invalid&type=history')->assertJsonValidationErrors(['association', 'type']);
        Mail::assertNothingSent();
    }
}
