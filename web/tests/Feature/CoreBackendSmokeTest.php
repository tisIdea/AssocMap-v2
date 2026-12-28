<?php

namespace Tests\Feature;

use App\Mail\AccountMessage;
use App\Models\Project;
use App\Models\User;
use App\Services\MembershipApplications;
use App\Services\MembershipIntake;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\AssociationTestCase;
use Tests\Support\PublicProjectSiteFixture;

class CoreBackendSmokeTest extends AssociationTestCase
{
    use PublicProjectSiteFixture;

    private const DAY = '2026-11-28';

    public function test_admin_establishes_an_association_and_registers_an_approved_project(): void
    {
        $csv = "first_name,middle_name,last_name,rsbsa_number,fishr_number,birth_date\n";
        foreach (range(1, 15) as $number) {
            $csv .= "Member{$number},,Smoke,,000{$number},1990-01-01\n";
        }

        $preview = $this->actingAs($this->admin)->post('/admin/associations/preview', [
            'name' => 'Smoke Association',
            'barangay_id' => $this->barangayId,
            'field_officer_id' => $this->officer->id,
            'members_csv' => UploadedFile::fake()->createWithContent('roster.csv', $csv),
        ])->assertOk();

        $this->post('/admin/associations', [
            'draft' => $preview->viewData('draftToken'),
            'selection' => json_encode(['approved_rows' => range(2, 16), 'reviewed_rows' => [], 'president_row' => 2]),
        ])->assertRedirect('/admin')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('memberships', 15);
        $association = DB::table('associations')->sole();
        $this->assertDatabaseHas('field_assignments', ['association_id' => $association->id, 'field_officer_id' => $this->officer->id]);
        $this->assertDatabaseHas('officer_terms', ['association_id' => $association->id, 'position' => 'president']);

        $project = $this->registerProject($association->id);
        $this->assertSame('Aquaculture', $project->project_type);
        $this->assertSame('Collective', $project->implementation_type);
        $this->assertNotNull($project->approval_document_id);
        $this->assertTrue(
            Storage::disk('local')->exists($project->approvalDocument->storage_key),
            'Expected the approval PDF on the local disk.',
        );
        $download = '/admin/projects/'.$project->id.'/approval-document';
        $this->get($download)->assertDownload('approval.pdf')->assertHeader('Cache-Control', 'no-store, private');
        if (DB::getDriverName() === 'pgsql') {
            $this->assertAdminPinWorkflow($project);
        }
        $this->actingAs($this->officer)->get($download)->assertForbidden();
    }

    private function assertAdminPinWorkflow(Project $project): void
    {
        DB::table('commodities')->insertOrIgnore(['name' => 'Milkfish']);
        $project->forceFill([
            'commodity_id' => DB::table('commodities')->where('name', 'Milkfish')->value('id'),
            'production_system' => 'Fish cage',
        ])->save();

        $editor = route('admin.projects.sites', $project);
        $sites = route('projects.sites.store', $project);
        $headers = ['Accept' => 'text/html'];
        $pin = ['name' => 'Smoke test pin', 'barangay_id' => $this->barangayId, 'latitude' => '10.25', 'longitude' => '123.75'];

        $this->get(route('admin.projects.show', $project))->assertOk()->assertSee($editor)->assertSee('Closure review');
        $this->get($editor)->assertOk()->assertDontSee('Add a pin')->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson($sites, $pin)->assertForbidden();
        $this->actingAs($this->officer)->postJson($sites, array_replace($pin, ['latitude' => '91']))
            ->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->postJson($sites, $pin)->assertCreated();
        $site = DB::table('project_sites')->sole();
        $this->assertSame($this->officer->id, (int) $site->published_by);
        $this->assertNotNull($site->published_at);

        $this->app['auth']->guard()->logout();
        $this->get(route('public.map'))->assertOk()->assertSee(route('public.project-sites'));
        $this->getJson(route('public.project-sites', ['association' => $project->association_id]))->assertJsonCount(1, 'features');
        $this->getJson(route('public.project-sites', ['association' => $project->association_id + 1000]))->assertJsonCount(0, 'features');
        $this->getJson(route('public.project-sites'))->assertExactJson([
            'type' => 'FeatureCollection',
            'features' => [[
                'type' => 'Feature', 'id' => $site->id,
                'geometry' => ['type' => 'Point', 'coordinates' => [123.75, 10.25]],
                'properties' => [
                    'name' => $pin['name'], 'project_name' => $project->project_name,
                    'association_id' => $project->association_id,
                    'association_name' => $project->association->name,
                    'membership_applications_open' => (bool) $project->association->membership_applications_open,
                    'barangay' => 'Test Barangay', 'municipality' => 'Test Municipality',
                    'species' => 'Milkfish', 'farming_method' => 'Fish cage',
                ],
            ]],
        ]);
        $this->get($editor)->assertRedirect(route('login'));
        $this->actingAs($this->officer)->get($editor)->assertForbidden();
        $this->actingAs($this->admin);

        $edit = $editor.'?edit='.$site->id;
        $this->get($edit)->assertOk()->assertSee('Save pin changes')->assertSee('value="10.25"', false);
        $this->put(route('projects.sites.update', [$project, $site->id]), array_replace($pin, ['name' => 'Revised smoke pin']), $headers)
            ->assertRedirect($editor);
        $this->get($editor)->assertOk()->assertSee('Revised smoke pin')->assertSee('Published');
        $this->getJson(route('public.project-sites'))->assertJsonPath('features.0.properties.name', 'Revised smoke pin');
    }

    public function test_new_application_requires_assigned_verification_but_no_minimum_attendance(): void
    {
        $association = $this->existingAssociation(1);
        $this->addPublicProjectSite($association->id, $this->barangayId, $this->officer->id);
        [$president] = $this->president($association->id);
        $otherOfficer = $this->otherOfficer();
        $payload = [
            'first_name' => 'New', 'last_name' => 'Applicant', 'contact_email' => 'applicant@example.test',
            'birth_date' => '1990-03-01', 'consent' => true,
        ];
        $submit = "/associations/{$association->id}/membership-applications";
        $this->postJson($submit, $payload)->assertUnprocessable();
        $this->actingAs($president)->patchJson("/member/associations/{$association->id}/membership-applications", ['open' => true])->assertNoContent();
        $this->app['auth']->guard()->logout();
        $application = app(MembershipApplications::class)->submit((string) $association->id, $payload)['id'];
        $this->assertDatabaseCount('membership_claims', 0);
        $this->assertDatabaseCount('memberships', 1);

        $verify = "/field-officer/membership-applications/{$application}/verify";
        $decide = "/member/membership-applications/{$application}/decision";
        $this->actingAs($president)->postJson($decide, ['decision' => 'approved'])->assertUnprocessable();
        $this->actingAs($otherOfficer)->postJson($verify, ['verified' => true, 'fishr_number' => '000015'])->assertNotFound();
        $this->actingAs($this->officer)->postJson($verify, [])->assertUnprocessable();
        $this->postJson($verify, ['verified' => true, 'fishr_number' => '000015'])->assertOk()->assertJsonPath('status', 'verified');
        $this->get("/field-officer/membership-applications/{$application}")->assertOk()
            ->assertSee('Awaiting membership decision')->assertDontSee('Waiting for qualifying attendance');
        $this->postJson($decide, ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($otherOfficer)->getJson($submit)->assertNotFound();
        $this->actingAs($president)->getJson($submit)->assertOk()->assertJsonPath('data.0.status', 'verified');
        $this->actingAs($president)->postJson($decide, ['decision' => 'approved'])->assertOk()->assertJsonPath('status', 'approved');
        $this->assertDatabaseCount('memberships', 2);
        $this->assertDatabaseHas('membership_applications', ['id' => $application, 'status' => 'approved', 'fishr_number' => null]);
        $this->assertDatabaseCount('membership_claims', 0);
    }

    public function test_president_can_manually_close_and_reopen_applications_after_a_meeting(): void
    {
        $association = $this->existingAssociation(1);
        [$president] = $this->president($association->id);
        $url = "/member/associations/{$association->id}/membership-applications";
        $this->actingAs($president)->patchJson($url, ['open' => true])->assertNoContent();
        $this->postJson("/member/associations/{$association->id}/meetings", [
            'title' => 'Qualifying meeting', 'starts_at' => '2026-12-01T09:00', 'qualifies_for_membership' => true,
        ])->assertCreated();
        $this->travelTo(Carbon::parse('2026-12-02 10:00', 'Asia/Manila'));
        $this->assertTrue(app(MembershipIntake::class)->isOpen($association->fresh()));
        $this->patchJson($url, ['open' => false])->assertNoContent();
        $this->assertFalse(app(MembershipIntake::class)->isOpen($association->fresh()));
        $this->patchJson($url, ['open' => true])->assertNoContent();
        $this->assertTrue(app(MembershipIntake::class)->isOpen($association->fresh()));
        $this->actingAs($this->officer)->patchJson($url, ['open' => false])->assertForbidden();
    }

    public function test_public_submission_enters_the_existing_officer_review_workflow(): void
    {
        Storage::fake('local');
        $association = $this->existingAssociation(1);
        $this->addPublicProjectSite($association->id, $this->barangayId, $this->officer->id);
        [$president, $presidentMember] = $this->president($association->id);
        $this->actingAs($president)->patchJson("/member/associations/{$association->id}/membership-applications", ['open' => true])->assertNoContent();
        $this->app['auth']->guard()->logout();

        $municipality = DB::table('barangays')->where('id', $this->barangayId)->value('municipality_id');
        DB::table('municipalities')->where('id', $municipality)->update(['is_active' => true]);
        $this->post(route('public.application.start', [$municipality, $association]))->assertRedirect(route('public.application.form'));
        $receipt = $this->postJson('/application', [
            'association_id' => $association->id, 'id_type' => 'PhilSys ID',
            'first_name' => 'Public', 'last_name' => 'Applicant', 'birth_date' => '1990-01-20', 'sex' => 'Female',
            'mobile' => '09123456789', 'email' => 'public-applicant@example.test', 'municipality_id' => $municipality,
            'barangay_id' => $this->barangayId, 'address' => 'Example Street', 'livelihood' => 'Fishing', 'privacy_accepted' => '1',
            'id_front' => UploadedFile::fake()->createWithContent('id.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII=')),
            'id_back' => UploadedFile::fake()->createWithContent('back.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII=')),
            'documents' => [UploadedFile::fake()->createWithContent('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII=')), UploadedFile::fake()->createWithContent('clearance.pdf', '%PDF-1.4 example')],
            'document_types' => ['2x2 ID photo', 'Residency / clearance'],
        ])->assertCreated();

        $application = DB::table('membership_applications')->where('contact_email', 'public-applicant@example.test')->first();
        $review = "/field-officer/membership-applications/{$application->id}";
        $this->actingAs($this->otherOfficer())->get($review)->assertNotFound();
        $this->actingAs($this->officer)->get($review)->assertOk()->assertSee('Example Street')->assertSee('Valid ID: PhilSys ID');
        $this->get("$review/documents/0")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->otherOfficer())->get("$review/documents/0")->assertNotFound();
        // A denied download reveals no subject.
        $this->assertDatabaseHas('audit_logs', ['event' => 'membership.document_accessed', 'outcome' => 'success', 'subject_id' => (string) $application->id, 'new_values' => null]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'membership.document_accessed', 'outcome' => 'denied', 'subject_id' => null]);
        $this->actingAs($this->officer)->getJson("/associations/{$association->id}/membership-applications")
            ->assertOk()->assertJsonPath('data.0.status', 'submitted');
        $this->postJson("/field-officer/membership-applications/{$application->id}/verify", ['verified' => true])
            ->assertOk()->assertJsonPath('status', 'verified');

        $secretary = User::factory()->create(['staff_role' => null]);
        $secretaryMember = DB::table('memberships')->insertGetId([
            'association_id' => $association->id, 'user_id' => $secretary->id,
            'first_name' => 'Test', 'last_name' => 'Secretary', 'joined_on' => self::DAY,
        ]);
        DB::table('officer_terms')->insert([
            'association_id' => $association->id, 'membership_id' => $secretaryMember,
            'position' => 'secretary', 'starts_on' => self::DAY, 'appointed_by' => $this->admin->id,
        ]);
        $meetings = "/member/associations/{$association->id}/meetings";
        foreach (['29', '30', '01'] as $index => $day) {
            $month = $index === 2 ? '12' : '11';
            $start = "2026-{$month}-{$day}T09:00";
            $meeting = $this->actingAs($president)->postJson($meetings, [
                'title' => 'Qualifying meeting', 'starts_at' => $start, 'qualifies_for_membership' => true,
            ])->assertCreated()->json('id');
            $this->travelTo(Carbon::parse($start, 'Asia/Manila')->addHour());
            $this->actingAs($secretary)->putJson("$meetings/$meeting/attendance", [
                'members' => [$presidentMember => 'absent', $secretaryMember => 'present'],
                'applicants' => [$application->id => 'present'],
            ])->assertNoContent();
            $this->patchJson("$meetings/$meeting", ['status' => 'finalized'])->assertNoContent();
        }
        $this->actingAs($president)->postJson("/member/membership-applications/{$application->id}/decision", ['decision' => 'approved'])->assertOk();
        $this->assertDatabaseHas('membership_applications', ['id' => $application->id, 'status' => 'approved', 'acceptance_method' => 'manual']);
        Mail::fake();
        $this->post('/logout');
        $this->postJson(route('public.application.tracking.lookup'), ['tracking_number' => $receipt->json('tracking_number')])
            ->assertOk()->assertJsonPath('account_linked', false);
        $this->post(route('account.signup.store'), [
            'association_id' => $association->id, 'full_name' => 'Public Applicant', 'email' => 'public-applicant@example.test',
        ])->assertRedirect(route('account.signup'));
        Mail::assertSent(AccountMessage::class);
        $link = Mail::sent(AccountMessage::class)->last()->link;
        $this->post($link, ['password' => 'local-password-123', 'password_confirmation' => 'local-password-123'])
            ->assertRedirect(route('account.login'));
        $this->postJson(route('public.application.tracking.lookup'), ['tracking_number' => $receipt->json('tracking_number')])
            ->assertOk()->assertJsonPath('account_linked', true);
        $this->post(route('account.login.store'), ['email' => 'public-applicant@example.test', 'password' => 'local-password-123'])
            ->assertRedirect(route('member.index'));
    }

    public function test_declining_a_verified_application_keeps_the_decision_without_creating_a_member(): void
    {
        $association = $this->existingAssociation(1);
        $this->addPublicProjectSite($association->id, $this->barangayId, $this->officer->id);
        [$president] = $this->president($association->id);
        $this->actingAs($president)->patchJson("/member/associations/{$association->id}/membership-applications", ['open' => true])->assertNoContent();
        $this->app['auth']->guard()->logout();
        $application = app(MembershipApplications::class)->submit((string) $association->id, [
            'first_name' => 'Second', 'last_name' => 'Applicant', 'contact_email' => 'second@example.test',
            'birth_date' => '1993-03-01', 'consent' => true,
        ])['id'];

        $this->actingAs($this->officer)->postJson("/field-officer/membership-applications/{$application}/verify", [
            'verified' => true,
        ])->assertOk();
        $decide = "/member/membership-applications/{$application}/decision";
        $this->actingAs($president)->postJson($decide, ['decision' => 'declined'])->assertUnprocessable()->assertJsonValidationErrors('decline_reason');
        $this->postJson($decide, ['decision' => 'declined', 'decline_reason' => 'residency'])
            ->assertOk()->assertJsonPath('status', 'declined');
        $this->assertDatabaseHas('membership_applications', [
            'id' => $application, 'verified_by' => $this->officer->id, 'decided_by' => $president->id,
            'applicant_decline_reason_code' => 'residency', 'membership_id' => null,
        ]);
        $this->assertDatabaseCount('memberships', 1);
    }

    public function test_staff_record_delivery_training_attendance_and_monitoring_against_targets(): void
    {
        $association = $this->existingAssociation(1);
        $project = $this->registerProject($association->id);
        // Historical targets remain visible for records created before project registration changed.
        $project->forceFill([
            'target_units' => '100', 'unit_label' => 'pieces', 'expected_production' => '50', 'production_unit' => 'kg',
            'expected_income' => '4000',
        ])->save();
        [, $member] = $this->president($association->id);
        $otherOfficer = $this->otherOfficer();
        $base = "/field-officer/projects/{$project->id}";
        $delivery = [
            'delivered_on' => self::DAY, 'item' => 'Fingerlings', 'stock_type' => 'fingerlings',
            'quantity' => '80', 'unit' => 'pieces', 'receipt_key' => (string) Str::uuid(),
        ];
        $this->actingAs($otherOfficer)->postJson("$base/deliveries", $delivery)->assertNotFound();
        $this->actingAs($this->officer)->postJson("$base/deliveries", $delivery)->assertCreated();
        $training = $this->postJson("$base/trainings", ['held_on' => self::DAY, 'title' => 'Aquaculture basics'])->assertCreated()->json('id');
        $url = "$base/trainings/$training/attendance";
        $attendance = ['membership_ids' => [$member]];
        $this->actingAs($otherOfficer)->putJson($url, $attendance)->assertNotFound();
        $this->actingAs($this->officer)->putJson($url, $attendance)->assertNoContent();
        $this->putJson($url, $attendance)->assertNoContent();
        $this->assertDatabaseCount('training_attendance', 1);
        $this->postJson("$base/visits", $this->visit('Regular'))->assertCreated();
        $harvest = $this->postJson("$base/harvests", [
            'cycle_id' => DB::table('project_production_cycles')->where('project_id', $project->id)->value('id'),
            'harvest_date' => self::DAY, 'quantity' => '40', 'unit' => 'kg',
        ])->assertCreated()->json('id');
        $sales = "$base/harvests/$harvest/sales";
        $sale = ['sale_date' => self::DAY, 'quantity_sold' => '20', 'unit_price' => '150'];
        $this->actingAs($otherOfficer)->postJson($sales, $sale)->assertNotFound();
        $this->actingAs($this->officer)->postJson($sales, $sale)->assertCreated();
        $this->postJson($sales, array_replace($sale, ['quantity_sold' => '20.01']))->assertUnprocessable()->assertJsonValidationErrors('quantity_sold');
        $this->getJson("/projects/{$project->id}/monitoring-summary")->assertOk()
            ->assertJsonPath('delivery.expected', '100.00')->assertJsonPath('delivery.actual', '80.00')
            ->assertJsonPath('production.expected', '50.00')->assertJsonPath('production.actual', '40.00')
            ->assertJsonPath('income.expected', '4000.00')->assertJsonPath('income.actual', '3000.00')
            ->assertJsonPath('income_generating', true)->assertJsonPath('status', 'Not Started');
    }

    public function test_pending_reports_and_official_issues_are_independent_closure_blockers(): void
    {
        $association = $this->existingAssociation(1);
        $project = $this->registerProject($association->id);
        [$member] = $this->president($association->id);
        $otherOfficer = $this->otherOfficer();
        $secretary = User::factory()->create(['staff_role' => null]);
        $secretaryMembership = DB::table('memberships')->insertGetId([
            'association_id' => $association->id, 'user_id' => $secretary->id, 'first_name' => 'Test',
            'last_name' => 'Secretary', 'joined_on' => self::DAY,
        ]);
        DB::table('officer_terms')->insert([
            'association_id' => $association->id, 'membership_id' => $secretaryMembership, 'position' => 'secretary',
            'starts_on' => self::DAY, 'appointed_by' => $this->admin->id,
        ]);

        $memberProject = "/member/projects/{$project->id}";
        $fieldProject = "/field-officer/projects/{$project->id}";
        $close = "/admin/projects/{$project->id}/close";
        $summary = "/projects/{$project->id}/monitoring-summary";
        $body = ['title' => 'Torn net', 'description' => 'A net needs repair.'];
        $outsider = User::factory()->create(['staff_role' => null]);
        $this->actingAs($outsider)->postJson("$memberProject/issues", $body)->assertNotFound();
        $report = $this->actingAs($member)->postJson("$memberProject/issues", $body)->assertCreated()->json('id');
        $anotherReport = $this->postJson("$memberProject/issues", ['title' => 'Same net', 'description' => 'Another report about the same damage.'])->assertCreated()->json('id');
        $dismissed = $this->postJson("$memberProject/issues", ['title' => 'Unrelated', 'description' => 'A different concern.'])->assertCreated()->json('id');
        $this->get("/projects/{$project->id}/issues")->assertOk()->assertSee('Awaiting review');
        $this->patchJson("$memberProject/issue-reports/$report", ['status' => 'logged'])->assertForbidden();
        $this->actingAs($this->admin)->getJson($summary)->assertJsonFragment(['Review all pending member reports.']);

        $this->actingAs($secretary)->patchJson("$memberProject/issue-reports/$report", ['status' => 'logged'])->assertNoContent();
        $issue = DB::table('project_issue_reports')->where('id', $report)->value('issue_id');
        $this->patchJson("$memberProject/issue-reports/$anotherReport", ['status' => 'duplicate', 'issue_id' => $issue])->assertNoContent();
        $this->patchJson("$memberProject/issue-reports/$dismissed", ['status' => 'dismissed'])->assertUnprocessable();
        $this->patchJson("$memberProject/issue-reports/$dismissed", ['status' => 'dismissed', 'review_reason' => 'Outside project scope.'])->assertNoContent();
        $this->assertDatabaseHas('project_issue_reports', ['id' => $report, 'reviewed_by' => $secretary->id, 'status' => 'logged']);
        $this->assertDatabaseCount('project_issues', 1);

        $this->actingAs($otherOfficer)->postJson("$fieldProject/issues/$issue/resolve", ['resolution' => 'Repaired.'])->assertNotFound();
        $this->actingAs($this->officer)->postJson("$fieldProject/issues/$issue/resolve", ['resolution' => 'Repaired.'])->assertUnprocessable();
        $this->postJson("$fieldProject/issues/$issue/investigate", ['corrective_action' => 'Replace damaged net.'])->assertOk();
        // An identical investigation can refresh timestamps without duplicating audit history.
        $this->postJson("$fieldProject/issues/$issue/investigate", ['corrective_action' => 'Replace damaged net.'])->assertOk();
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'operation.issue_investigated')->where('subject_id', (string) $issue)->count());
        $this->getJson($summary)->assertJsonFragment(['Resolve all open official issues.']);
        $this->postJson("$fieldProject/issues/$issue/resolve", ['resolution' => 'Net repaired.'])->assertOk();
        $this->postJson("$fieldProject/visits", $this->visit('Final'))->assertCreated();
        $this->postJson("$fieldProject/deliveries", ['item' => 'Nets', 'quantity' => '2', 'unit' => 'pieces', 'delivered_on' => self::DAY])->assertCreated();
        $this->postJson("$fieldProject/trainings", ['title' => 'Net maintenance', 'held_on' => self::DAY])->assertCreated();
        $this->getJson($summary)->assertJsonPath('closure.blockers', ['An approved income stability rule is required.']);
        $this->postJson($close)->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.projects.show', $project))->assertOk()
            ->assertSee('An approved income stability rule is required.')->assertDontSee('Confirm project closure');
        $this->postJson($close)->assertUnprocessable();
        $this->assertNull($project->fresh()->actual_end_date);
        // A blocked closure must produce a failed attempt, never a successful lifecycle event.
        $this->assertDatabaseHas('audit_logs', ['event' => 'project.closed', 'outcome' => 'failed', 'actor_id' => (string) $this->admin->id]);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'project.closed', 'outcome' => 'success']);
        $this->actingAs($member)->get("/projects/{$project->id}/issues")->assertOk()->assertSee('resolved')->assertSee('Outside project scope.');
    }

    public function test_postgis_pins_are_scoped_and_only_published_pins_on_eligible_projects_are_public(): void
    {
        $this->skipIfNotPostgres();
        $association = $this->existingAssociation(1);
        $project = $this->registerProject($association->id);
        $otherOfficer = $this->otherOfficer();
        $siteMunicipality = DB::table('municipalities')->insertGetId([
            'province_id' => DB::table('municipalities')->value('province_id'),
            'name' => 'Site Municipality', 'psgc_code' => '0702202000',
        ]);
        $siteBarangay = DB::table('barangays')->insertGetId([
            'municipality_id' => $siteMunicipality, 'name' => 'Site Barangay', 'psgc_code' => '0702202001',
        ]);
        $sites = "/projects/{$project->id}/sites";
        $public = '/map/project-sites.geojson';
        $pin = ['barangay_id' => $siteBarangay, 'longitude' => 123.75, 'latitude' => 10.25, 'name' => 'Cage site'];
        $this->actingAs($otherOfficer)->postJson($sites, $pin)->assertNotFound();
        $this->actingAs($this->officer)->postJson($sites, array_replace($pin, ['latitude' => 123.75]))->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->postJson($sites, array_replace($pin, ['longitude' => -181]))->assertUnprocessable()->assertJsonValidationErrors('longitude');
        $first = $this->postJson($sites, $pin)->assertCreated()->json('id');
        $second = $this->postJson($sites, array_replace($pin, ['name' => 'Other site']))->assertCreated()->json('id');
        $this->assertDatabaseCount('project_sites', 2);
        $this->assertStoredPoint($first);
        $this->getJson($public)->assertExactJson(['type' => 'FeatureCollection', 'features' => []]);
        $this->actingAs($otherOfficer)->patchJson("$sites/$first/publication", ['published' => true])->assertNotFound();
        $this->actingAs($this->officer)->patchJson("$sites/$first/publication", ['published' => true])->assertNoContent();
        $this->app['auth']->guard()->logout();
        $this->getJson($public)->assertHeader('Content-Type', 'application/geo+json')->assertExactJson([
            'type' => 'FeatureCollection',
            'features' => [[
                'type' => 'Feature', 'id' => $first,
                'geometry' => ['type' => 'Point', 'coordinates' => [123.75, 10.25]],
                'properties' => ['name' => 'Cage site', 'project_name' => 'Milkfish cages', 'barangay' => 'Site Barangay', 'municipality' => 'Site Municipality'],
            ]],
        ]);
        $this->actingAs($this->admin)->patchJson("$sites/$first/publication", ['published' => false])->assertNoContent();
        $this->getJson($public)->assertJsonCount(0, 'features');
        $this->patchJson("$sites/$second/publication", ['published' => true])->assertNoContent();
        $this->putJson("$sites/$second", array_replace($pin, ['name' => 'Revised site']))->assertNoContent();
        $this->getJson($public)->assertJsonCount(0, 'features');
        $this->patchJson("$sites/$second/publication", ['published' => true])->assertNoContent();
        $this->deleteJson("$sites/$second")->assertNoContent();
        $this->getJson($public)->assertJsonCount(0, 'features');
        $this->patchJson("$sites/$first/publication", ['published' => true])->assertNoContent();
        DB::table('projects')->where('id', $project->id)->update(['implementation_status' => 'Cancelled']);
        $this->getJson($public)->assertJsonCount(0, 'features');
        DB::table('projects')->where('id', $project->id)->update(['implementation_status' => 'Not Started']);
        DB::table('projects')->where('id', $project->id)->update(['archived_at' => now()]);
        $this->getJson($public)->assertJsonCount(0, 'features');
    }

    public function test_directions_are_available_only_for_published_pins_and_reuse_the_site_coordinates(): void
    {
        $this->skipIfNotPostgres();
        $association = $this->existingAssociation(1);
        $project = $this->registerProject($association->id);
        $sites = "/projects/{$project->id}/sites";
        $pin = ['barangay_id' => $this->barangayId, 'longitude' => 123.75, 'latitude' => 10.25, 'name' => 'Cage site'];
        $site = $this->actingAs($this->officer)->postJson($sites, $pin)->assertCreated()->json('id');
        $route = "/map/project-sites/$site/route";
        $start = ['longitude' => 123.749, 'latitude' => 10.249, 'mode' => 'walk'];
        config(['services.mapbox.directions_token' => 'pk.stub']);
        Http::preventStrayRequests();
        Http::fake(['api.mapbox.com/*' => Http::response(['code' => 'NoRoute'])]);
        $this->postJson($route, $start)->assertUnprocessable()->assertExactJson(['code' => 'no_route']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/mapbox/walking/123.749,10.249;123.75,10.25'));

        DB::table('project_sites')->where('id', $site)->update(['published_at' => null, 'published_by' => null]);
        $this->postJson($route, $start)->assertNotFound();
        Http::assertSentCount(1);
    }

    public function test_gis_workspace_rechecks_current_assignment_for_browsing_and_open_forms(): void
    {
        $this->skipIfNotPostgres();
        $association = $this->existingAssociation(1);
        $other = $this->otherOfficer();
        $otherAssociation = DB::table('field_assignments')->where('field_officer_id', $other->id)->value('association_id');
        $project = $this->registerProject($association->id, 'GIS-1', 'Western milkfish project');
        $otherProject = $this->registerProject($otherAssociation, 'GIS-2', 'Eastern tilapia project');
        $pin = ['name' => 'Western cage', 'barangay_id' => $this->barangayId, 'latitude' => 10.25, 'longitude' => 123.75];
        $eastArea = DB::table('municipalities')->insertGetId([
            'province_id' => DB::table('municipalities')->value('province_id'), 'name' => 'Eastern site area', 'psgc_code' => '0702202000',
        ]);
        $eastBarangay = DB::table('barangays')->insertGetId([
            'municipality_id' => $eastArea, 'name' => 'Eastern site barangay', 'psgc_code' => '0702202001',
        ]);
        $first = "/projects/{$project->id}/sites";
        $second = "/projects/{$otherProject->id}/sites";
        $site = $this->actingAs($this->officer)->postJson($first, $pin)->assertCreated()->json('id');
        $otherSite = $this->actingAs($other)->postJson($second, array_replace($pin, ['name' => 'Eastern cage', 'barangay_id' => $eastBarangay]))
            ->assertCreated()->json('id');

        $this->actingAs($this->admin)->get('/gis')->assertOk()->assertSee('Western cage')->assertSee('Eastern cage');
        $this->get('/gis?view=list&area='.$eastArea)->assertOk()->assertSee('Eastern cage')->assertDontSee('Western cage');
        $this->get('/gis?view=list&association='.$association->id)->assertOk()->assertSee('Western cage')->assertDontSee('Eastern cage');
        $this->actingAs($this->officer)->get('/gis')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Western cage')->assertDontSee('Eastern cage')->assertDontSee($otherProject->project_name);
        $this->get('/gis?view=list&q=Eastern')->assertOk()->assertDontSee('Eastern cage')->assertDontSee($otherProject->project_name);
        $this->get('/gis?project='.$otherProject->id.'&mode=add')->assertNotFound();
        $this->get('/gis/locations/'.$otherSite)->assertNotFound();
        $editor = '/gis/locations/'.$site.'?mode=edit';
        $this->get($editor)->assertOk()->assertSee('Save pin changes');
        $this->actingAs($other)->get('/gis?view=list')->assertOk()->assertSee('Eastern cage')->assertDontSee('Western cage');

        DB::transaction(function () use ($association, $other): void {
            DB::table('field_assignments')->where('association_id', $association->id)->update(['ends_on' => self::DAY]);
            DB::table('field_assignments')->insert([
                'association_id' => $association->id, 'field_officer_id' => $other->id,
                'capacity_slot' => 2, 'starts_on' => self::DAY,
            ]);
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        });

        $this->actingAs($this->officer)->get('/gis')->assertOk()->assertDontSee('Western cage')->assertDontSee($project->project_name);
        $this->get($editor)->assertNotFound();
        $this->getJson($first)->assertNotFound();
        $this->from($editor)->put("$first/$site?workspace=gis", array_replace($pin, ['name' => 'Stale form edit']), ['Accept' => 'text/html'])
            ->assertNotFound();
        $this->postJson($first, [])->assertNotFound();
        $this->patchJson("$first/$site/publication", ['published' => true])->assertNotFound();
        $this->deleteJson("$first/$site")->assertNotFound();
        $this->assertDatabaseHas('project_sites', ['id' => $site, 'name' => 'Western cage', 'published_at' => null, 'archived_at' => null]);
        $this->actingAs($other)->get($editor)->assertOk()->assertSee('Save pin changes');
        $this->putJson("$first/$site", array_replace($pin, ['name' => 'Updated by new officer']))->assertNoContent();
        $this->patchJson("$first/$site/publication", ['published' => true])->assertNoContent();
        $this->get('/gis?view=list&publication=published&area='.DB::table('municipalities')->value('id'))
            ->assertOk()->assertSee('Updated by new officer')->assertDontSee('Eastern cage');
    }

    private function registerProject(int $associationId, string $code = 'SMOKE-1', string $name = 'Milkfish cages'): Project
    {
        Storage::fake('local');
        $this->actingAs($this->admin)->post('/admin/projects', [
            'association_id' => $associationId, 'project_code' => $code, 'project_name' => $name,
            'approval_pdf' => UploadedFile::fake()->createWithContent('approval.pdf', "%PDF-1.4\n%%EOF\n"),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $project = Project::query()->where('association_id', $associationId)->latest('id')->firstOrFail();
        $this->assertMatchesRegularExpression('/^AQ-[0-9A-HJKMNP-TV-Z]{26}$/', $project->project_code);

        return $project;
    }

    private function president(int $associationId): array
    {
        $user = User::factory()->create(['staff_role' => null]);
        $membership = DB::table('memberships')->insertGetId([
            'association_id' => $associationId, 'user_id' => $user->id, 'first_name' => 'Test',
            'last_name' => 'President', 'joined_on' => self::DAY,
        ]);
        DB::table('officer_terms')->insert([
            'association_id' => $associationId, 'membership_id' => $membership, 'position' => 'president',
            'starts_on' => self::DAY, 'appointed_by' => $this->admin->id,
        ]);

        return [$user, $membership];
    }

    private function otherOfficer(): User
    {
        $assigned = $this->officer;
        $this->officer = $other = User::factory()->create(['staff_role' => 'field_officer']);
        $this->existingAssociation(1);
        $this->officer = $assigned;

        return $other;
    }

    private function visit(string $type): array
    {
        return ['visit_date' => self::DAY, 'visit_type' => $type, 'observations' => 'Visited site', 'recommendations' => 'Continue monitoring'];
    }

    private function skipIfNotPostgres(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires PostgreSQL/PostGIS.');
        }
    }

    private function assertStoredPoint(int $site): void
    {
        $extension = DB::selectOne(<<<'SQL'
            SELECT n.nspname FROM pg_catalog.pg_extension e
            JOIN pg_catalog.pg_namespace n ON n.oid = e.extnamespace WHERE e.extname = 'postgis'
            SQL);
        $schema = DB::connection()->getQueryGrammar()->wrap($extension->nspname);
        $point = DB::table('project_sites')->where('id', $site)->selectRaw("{$schema}.st_asewkt(geom) AS point")->sole();

        $this->assertSame('SRID=4326;POINT(123.75 10.25)', $point->point);
    }
}
