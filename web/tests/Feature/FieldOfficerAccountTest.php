<?php

namespace Tests\Feature;

use App\Mail\AccountMessage;
use App\Models\Association;
use App\Models\User;
use App\Support\UuidRecord;
use Database\Seeders\CebuBarangaySeeder;
use Database\Seeders\CebuGeographySeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ApprovedFieldProject;
use Tests\Support\RefreshAssocMapDatabase;
use Tests\Support\UuidFixtures;
use Tests\TestCase;

class FieldOfficerAccountTest extends TestCase
{
    use ApprovedFieldProject;
    use RefreshAssocMapDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
    }

    public function test_resending_invalidates_the_old_invitation_and_acceptance_is_single_use(): void
    {
        $admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->actingAs($admin)->get(route('admin.invitations.index'))->assertOk();
        $this->post(route('admin.invitations.store'), ['email' => 'Officer@example.test'])->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'officer@example.test', 'role' => 'field_officer', 'status' => 'invited']);
        $old = Mail::sent(AccountMessage::class)->sole()->link;
        $invitation = DB::table('field_officer_invitations')->where('invited_by', $admin->id)->sole();
        $this->assertTrue(hash('sha256', basename(parse_url($old, PHP_URL_PATH))) === $invitation->token_hash);
        $this->post(route('admin.invitations.resend', $invitation->id))->assertRedirect();
        $new = Mail::sent(AccountMessage::class)->last()->link;
        $this->assertTrue($old !== $new);
        $this->post('/logout');
        $this->get($old)->assertNotFound();
        $this->get($new)->assertOk()->assertSee('Accept Field Officer invitation')->assertSee('officer@example.test');
        $fields = ['first_name' => 'Test', 'last_name' => 'Officer', 'password' => 'local-password-123', 'password_confirmation' => 'local-password-123'];
        $this->post($new, $fields + ['email' => 'other@example.test', 'role' => 'admin'])->assertRedirect(route('account.login'));
        $this->assertDatabaseHas('users', ['email' => 'officer@example.test', 'role' => 'field_officer', 'status' => 'active']);
        $this->post($new, $fields)->assertNotFound();
        $this->post(route('account.login.store'), ['email' => 'officer@example.test', 'password' => 'local-password-123'])->assertRedirect(route('field-officer.index'));
        $this->get(route('field-officer.index'))->assertOk()->assertSee('<h1>Dashboard</h1>', false)
            ->assertDontSee('id="assigned-heading"', false);
    }

    public function test_invitation_get_and_post_require_a_signature_for_the_configured_https_origin(): void
    {
        config(['app.url' => 'https://office.example.test', 'trustedproxy.proxies' => '192.0.2.5']);
        $admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->actingAs($admin)->post(route('admin.invitations.store'), ['email' => 'signed@example.test'])->assertRedirect();
        $link = Mail::sent(AccountMessage::class)->sole()->link;
        $path = parse_url($link, PHP_URL_PATH);
        $this->assertSame('https', parse_url($link, PHP_URL_SCHEME));
        $this->assertSame('office.example.test', parse_url($link, PHP_URL_HOST));
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        $this->assertSame((string) Carbon::parse(DB::table('field_officer_invitations')->where('invited_by', $admin->id)->value('expires_at'))->timestamp, $query['expires'] ?? null);
        $this->post('/logout');

        foreach ([
            'https://office.example.test'.$path,
            $link.'&edited=1',
            str_replace('https://office.example.test', 'https://other.example.test', $link),
            str_replace('https://', 'http://', $link),
        ] as $invalid) {
            $this->get($invalid)->assertForbidden();
            $this->post($invalid)->assertForbidden();
        }

        $forwardedUrl = str_replace('https://office.example.test', 'http://internal.example.test', $link);
        $forwarded = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'office.example.test', 'X-Forwarded-Port' => '443'];
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.6'])->get($forwardedUrl, $forwarded)->assertForbidden();
        $page = $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.5'])->get($forwardedUrl, $forwarded)
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');

        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $this->assertTrue($document->getElementsByTagName('form')->item(0)?->getAttribute('action') === $link);
        $this->post($forwardedUrl, [], $forwarded)->assertSessionHasErrors(['first_name', 'last_name', 'password']);
        $this->assertDatabaseHas('users', ['email' => 'signed@example.test', 'status' => 'invited']);
    }

    public function test_invitation_filters_and_dashboard_use_the_signed_expiry_instant(): void
    {
        $admin = User::factory()->create(['staff_role' => 'system_admin']);
        $email = 'boundary@example.test';
        $this->actingAs($admin)->post(route('admin.invitations.store'), ['email' => $email])->assertRedirect();
        $link = Mail::sent(AccountMessage::class)->sole()->link;
        parse_str(parse_url($link, PHP_URL_QUERY), $query);
        $expiry = Carbon::createFromTimestampUTC((int) $query['expires']);
        $this->travelTo($expiry->copy()->subSecond());
        $this->get(route('admin.invitations.index', ['state' => 'pending']))->assertOk()->assertSee($email);
        $this->get(route('admin.invitations.index', ['state' => 'expired']))->assertOk()->assertDontSee($email);
        $before = $this->get(route('admin'))->assertOk()->viewData('attention')['invitations'];

        $this->travelTo($expiry);
        $this->get(route('admin.invitations.index', ['state' => 'pending']))->assertOk()->assertDontSee($email);
        $this->get(route('admin.invitations.index', ['state' => 'expired']))->assertOk()->assertSee($email);
        $this->assertSame($before + 1, $this->get(route('admin'))->assertOk()->viewData('attention')['invitations']);
    }

    public function test_failed_address_correction_only_repopulates_the_selected_invitation(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'system_admin']));
        foreach (['first@example.test', 'second@example.test'] as $email) {
            $this->post(route('admin.invitations.store'), ['email' => $email])->assertSessionHasNoErrors();
        }
        $id = DB::table('field_officer_invitations')->where('email', 'first@example.test')->value('id');
        $index = route('admin.invitations.index', ['state' => 'pending']);
        $this->from($index)->post(route('admin.invitations.correct', $id), [
            '_method' => 'PATCH', 'invitation_id' => $id, 'revision' => 0,
            'email' => 'second@example.test', 'reason' => 'Address typo',
        ])->assertRedirect($index)->assertSessionHasErrors('email');

        $page = $this->get($index)->assertOk()->assertSee('Choose an unused replacement address.');
        $document = new DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new DOMXPath($document);
        $this->assertSame('', $xpath->evaluate('string(//input[@id="email"]/@value)'));
        $this->assertCount(1, $xpath->query('//details[@open]//form[input[@name="revision"]]'));
        $this->assertSame('second@example.test', $xpath->evaluate("//details[@open]//input[@id='replacement-$id']/@value")->item(0)?->value);
        $this->assertCount(1, $xpath->query('//input[@name="reason" and @value="Address typo"]'));
    }

    public function test_database_queue_worker_sends_the_encrypted_invitation_with_its_original_origin(): void
    {
        $queue = 'invitation-'.Str::uuid();
        config([
            'app.url' => 'https://office.example.test',
            'queue.default' => 'database',
            'queue.connections.database.queue' => $queue,
        ]);
        $admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->actingAs($admin)->post(route('admin.invitations.store'), ['email' => 'queue@example.test'])->assertRedirect();
        Mail::assertNothingSent();
        $job = DB::table('jobs')->where('queue', $queue)->sole();
        $this->assertTrue(! str_contains($job->payload, 'office.example.test'));

        config(['app.url' => 'http://worker.example.test']);
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--queue' => $queue])
            ->assertSuccessful();

        $message = Mail::sent(AccountMessage::class)->sole();
        $link = $message->link;
        $this->assertSame('office.example.test', parse_url($link, PHP_URL_HOST));
        $this->assertSame('https', parse_url($link, PHP_URL_SCHEME));
        $mail = $message->send((new MailManager($this->app))->mailer('array'))->getOriginalMessage();
        $html = $mail->getHtmlBody();
        $text = $mail->getTextBody();
        $this->assertNotEmpty($html);
        $this->assertNotEmpty($text);
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $button = (new DOMXPath($document))->query('//a[contains(@class, "button") and normalize-space(.) = "Accept invitation"]')->item(0);
        $this->assertTrue($button?->getAttribute('href') === $link);
        $this->assertTrue(str_contains($html, '48 hours'));
        $this->assertTrue(str_contains($text, '48 hours'));
        $this->assertTrue(str_contains($text, $link));
        $this->get($link)->assertOk();
        $this->assertDatabaseMissing('jobs', ['id' => $job->id]);
        $this->assertDatabaseMissing('failed_jobs', ['queue' => $queue]);
    }

    public function test_invalid_invitation_url_keeps_the_current_invitation_usable(): void
    {
        $admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->actingAs($admin)->post(route('admin.invitations.store'), ['email' => 'current@example.test'])->assertRedirect();
        $current = DB::table('field_officer_invitations')->where('invited_by', $admin->id)->sole();
        $link = Mail::sent(AccountMessage::class)->sole()->link;

        config(['app.url' => 'https://']);
        $this->post(route('admin.invitations.resend', $current->id))->assertSessionHasErrors('email');

        $this->app->instance('env', 'production');
        config(['app.url' => 'http://office.example.test']);
        $this->withSession(['_token' => 'synthetic-csrf'])
            ->post(route('admin.invitations.resend', $current->id), ['_token' => 'synthetic-csrf'])
            ->assertSessionHasErrors('email');

        $this->assertTrue(DB::table('field_officer_invitations')->where('invited_by', $admin->id)->sole()->token_hash === $current->token_hash);
        Mail::assertSentCount(1);
        $this->get($link)->assertOk();
    }

    public function test_expired_or_revoked_links_and_duplicate_accounts_are_rejected(): void
    {
        $admin = User::factory()->create(['staff_role' => 'system_admin', 'email' => 'existing@example.test']);
        $this->actingAs($admin)->post(route('admin.invitations.store'), ['email' => 'EXISTING@example.test'])->assertSessionHasErrors('email');
        Mail::assertNothingSent();
        $this->post(route('admin.invitations.store'), ['email' => 'expired@example.test'])->assertRedirect();
        $link = Mail::sent(AccountMessage::class)->last()->link;
        $this->travel(49)->hours();
        $this->get($link)->assertForbidden();
        $this->post($link)->assertForbidden();
        $id = DB::table('field_officer_invitations')->where('invited_by', $admin->id)->value('id');
        $this->post(route('admin.invitations.resend', $id))->assertRedirect();
        $new = Mail::sent(AccountMessage::class)->last()->link;
        $reserved = DB::table('field_officer_invitations')->where('id', $id)->value('user_id');
        $this->delete(route('admin.invitations.revoke', $id), ['revision' => 1, 'reason' => 'Unclaimed invitation'])->assertRedirect();
        $this->get($new)->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => 'expired@example.test']);
        $this->assertDatabaseHas('users', ['id' => $reserved, 'status' => 'suspended', 'is_active' => false]);
        $this->assertDatabaseHas('account_lifecycle_events', ['user_id' => $reserved, 'actor_id' => $admin->id, 'action' => 'invitation_cancelled']);
    }

    public function test_the_workspace_and_visit_form_only_open_currently_assigned_projects(): void
    {
        Storage::fake('local');
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $admin = User::factory()->create(['staff_role' => 'system_admin']);
        $assigned = User::factory()->create(['staff_role' => 'field_officer']);
        $other = User::factory()->create(['staff_role' => 'field_officer']);
        $today = now('Asia/Manila')->toDateString();
        $barangay = DB::table('barangays')->orderBy('id')->value('id');
        $projects = [];
        foreach (['Assigned' => $assigned, 'Other' => $other] as $name => $officer) {
            $association = UuidRecord::insert(DB::table('associations'), [
                'name' => "$name association", 'barangay_id' => $barangay, 'coverage_from' => $today, 'created_by' => $admin->id,
            ]);
            UuidFixtures::insert(DB::table('field_assignments'), [
                'association_id' => $association, 'field_officer_id' => $officer->id, 'capacity_slot' => 1, 'starts_on' => $today,
            ]);
            $projects[$name] = $this->approvedFieldProject($admin, Association::findOrFail($association), $name)->id;
        }

        $this->get(route('field-officer.index'))->assertRedirect(route('account.login'));
        $this->post(route('account.login.store'), ['email' => $assigned->email, 'password' => 'password'])->assertRedirect(route('field-officer.index'));
        $this->get(route('field-officer.index'))->assertOk()->assertSee('Assigned association')->assertDontSee('Other association');
        $url = route('field-officer.projects.show', ['project' => $projects['Assigned'], 'tab' => 'visits']);
        $this->get($url)->assertOk()->assertSee('Record Visit')->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('field-officer.projects.show', $projects['Other']))->assertNotFound();
        $visit = ['visit_date' => $today, 'observations' => 'Checked the cages.', 'recommendations' => 'Monitor next week.'];
        $this->post(route('field-officer.projects.visits.store', $projects['Other']), $visit)->assertNotFound();
        $this->post(route('field-officer.projects.visits.store', $projects['Assigned']), $visit)->assertRedirect($url);
        $this->assertDatabaseHas('project_visits', ['project_id' => $projects['Assigned'], 'field_officer_id' => $assigned->id]);
    }
}
