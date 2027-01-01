<?php

namespace Tests\ProjectPhase2A;

use App\Mail\AccountMessage;
use App\Models\Membership;
use App\Models\User;
use App\Services\ApplicantActions;
use App\Services\FieldOfficerInvitations;
use App\Services\MembershipApplications;
use App\Services\MembershipClaims;
use App\Support\PublicApplicationRequirements;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\MembershipEmailFixture;

trait RemainingLifecycleScenarios
{
    private function lifecycleApplicant(): string
    {
        $this->association->forceFill(['membership_applications_open' => true])->save();
        $id = app(MembershipApplications::class)->submit($this->association->id, [
            'first_name' => 'Test', 'last_name' => 'Returning', 'birth_date' => '1985-01-01', 'contact_email' => 'returning@example.test',
            'tracking_number' => 'AM-TR-20261226-000001', 'tracking_access_hash' => bcrypt(str_repeat('A', 32)),
        ])['id'];
        DB::table('membership_applications')->where('id', $id)->update(['submitted_at' => now()->subDays(8)]);

        return $id;
    }

    public function test_remaining_returning_owner_needs_both_proofs_and_keeps_suspension(): void
    {
        $owner = User::factory()->create(['password' => bcrypt('original password'), 'membership_access_revoked_at' => now(), 'status' => 'suspended']);
        $prior = $this->membershipRecord($this->membershipOtherAssociation(), ['user_id' => $owner->id, 'joined_on' => $this->yesterday, 'ended_on' => $this->today, 'first_name' => 'Test', 'last_name' => 'Returning']);
        $id = $this->lifecycleApplicant();
        foreach ([3, 2, 1] as $day) {
            $this->membershipMeeting([$id], $day, true);
        }
        $this->assertSame('approved', app(MembershipApplications::class)->verify($this->fo, $id, [])['status']);
        $member = Membership::findOrFail(DB::table('membership_applications')->where('id', $id)->value('membership_id'));
        $tracking = $this->trackApplicant()->assertJsonFragment(['actions' => ['link']]);
        $data = ['email' => $owner->email, 'birth_date' => '1985-01-01', 'context' => $tracking->json('context'), 'password' => 'original password'];
        $url = route('account.return');
        $this->postJson($url, ['password' => 'wrong'] + $data)->assertUnprocessable();
        $this->postJson($url, ['birth_date' => '1984-01-01'] + $data)->assertUnprocessable();
        $this->assertNull($member->fresh()->user_id);
        $this->post($url, $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($owner->id, $member->fresh()->user_id);
        $this->assertSame($owner->id, $prior->fresh()->user_id);
        $this->assertNull($owner->fresh()->membership_access_revoked_at);
        $this->assertFalse($owner->fresh()->is_active);
        $this->postJson($url, $data)->assertUnprocessable();
    }

    private function trackApplicant()
    {
        return $this->postJson(route('public.application.tracking.lookup'), [
            'tracking_number' => 'AM-TR-20261226-000001-'.str_repeat('A', 32),
        ])->assertOk();
    }

    private function applicantGrant(string $id, string $action = 'receipt'): array
    {
        $app = DB::table('membership_applications')->find($id);

        return ['id' => $id, 'association' => $app->association_id, 'revision' => $app->revision, 'status' => $app->status,
            'action' => $action, 'mailbox' => hash('sha256', $app->contact_email),
            'version' => (string) Str::uuid(), 'receipt' => $app->tracking_access_hash, 'expires' => now()->addMinutes(5)->timestamp];
    }

    public function test_remaining_correction_proof_and_reverification_retains_attendance(): void
    {
        $id = $this->lifecycleApplicant();
        config(['filesystems.private_uploads' => 'local']);
        Storage::fake('local');
        $details = ['municipality_id' => $this->barangay->municipality_id, 'id_type' => 'PhilSys ID', 'barangay_id' => $this->barangay->id];
        DB::table('membership_applications')->where('id', $id)->update([
            'encrypted_details' => Crypt::encryptString(json_encode($details)),
            'encrypted_documents' => Crypt::encryptString('[]')]);
        $decision = ['decision' => 'returned', 'revision' => 0, 'decline_reason' => 'Replace address'];
        $url = route('membership-applications.review-decision', $id);
        $this->actingAs($this->formerFo)->postJson($url, $decision)->assertNotFound();
        $this->actingAs($this->fo)->postJson($url, $decision)->assertOk();
        $this->postJson($url, $decision)->assertConflict();
        foreach ([3, 2, 1] as $day) {
            $this->membershipMeeting([$id], $day, true);
        }
        app(MembershipApplications::class)->recheckVerified($this->association->id, $this->fo);
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'status' => 'returned']);
        $grant = $this->applicantGrant($id, 'correct');
        $data = ['version' => $grant['version'], 'same_person' => 1, 'mobile' => '09123456789', 'address' => 'Corrected', 'livelihood' => 'Fish', 'sex' => 'Male', 'barangay_id' => $this->barangay->id];
        $this->postJson(route('applicant.correct'), $data)->assertForbidden();
        $this->withSession(['applicant_access' => $grant])->postJson(route('applicant.correct'), $data + [
            'email' => 'other@example.test', 'contact_email' => 'other@example.test',
        ])->assertJsonValidationErrors(['email', 'contact_email']);
        $this->withSession(['applicant_access' => $grant])->get(route('applicant.show'))->assertOk()->assertSee('Replace address');
        $this->postJson(route('applicant.correct'), $data + ['last_name' => 'Other'])->assertUnprocessable();
        $pdf = "%PDF-1.4\nSynthetic correction\n%%EOF";
        $identity = ['first_name' => 'Corrected', 'last_name' => 'Returning', 'birth_date' => '1985-01-02'];
        $this->postJson(route('applicant.correct'), $data + ['identity' => ['birth_date' => now()->toDateString()] + $identity])->assertUnprocessable();
        $this->post(route('applicant.correct'), $data + ['identity' => $identity, 'residency' => UploadedFile::fake()->createWithContent('corrected.pdf', $pdf)])->assertSessionHasNoErrors()->assertRedirect();
        $url = route('membership-applications.document', [$id, 0]);
        $this->get($url)->assertOk()->assertContent($pdf);
        $this->actingAs($this->formerFo)->get($url)->assertNotFound();
        $this->actingAs($this->fo);
        $this->postJson(route('membership-applications.verify', $id), ['verified' => 1, 'revision' => 0])->assertConflict();
        $verify = route('membership-applications.verify', $id);
        $this->get(route('membership-applications.review', $id))->assertOk()->assertSee('original applicant');
        $this->postJson($verify, ['verified' => 1, 'revision' => 2])->assertUnprocessable();
        $this->postJson($verify, ['verified' => 1, 'revision' => 2, 'same_identity_reviewed' => 1,
            'identity' => ['first_name' => 'Officer override']])->assertUnprocessable();
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'first_name' => 'Test', 'revision' => 2]);
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'status' => 'submitted', 'birth_date' => '1985-01-01']);
        $this->postJson($verify, ['verified' => 1, 'revision' => 2, 'same_identity_reviewed' => 1])->assertOk()->assertJsonPath('status', 'approved');
        $this->assertDatabaseHas('memberships', ['id' => DB::table('membership_applications')->where('id', $id)->value('membership_id'), 'first_name' => 'Corrected', 'birth_date' => '1985-01-02']);
        $this->assertDatabaseHas('account_lifecycle_events', ['application_id' => $id, 'action' => 'same_applicant_confirmed', 'actor_id' => $this->fo->id]);
    }

    public function test_remaining_officer_formatting_and_identity_payloads_are_rejected_without_writes(): void
    {
        $id = $this->lifecycleApplicant();
        $url = route('membership-applications.verify', $id);
        $format = ['first_name' => 'TEST', 'last_name' => 'Returning'];
        $data = ['verified' => 1, 'revision' => 0, 'fishr_number' => 'new-registry'];
        $snapshot = fn () => [
            (array) DB::table('membership_applications')->find($id),
            DB::table('account_lifecycle_events')->where('application_id', $id)->orderBy('id')->get()->toJson(),
            DB::table('memberships')->count(),
        ];
        $before = $snapshot();
        $this->actingAs($this->fo);
        foreach ([
            ['format' => $format, 'format_reason' => 'Match capitalization on ID'],
            ['format' => null], ['format_reason' => ''], ['format' => []],
            ['identity' => $format], ['pending_identity' => $format], ['first_name' => 'TEST'],
            ['middle_name' => 'Changed'], ['last_name' => 'Changed'], ['suffix' => 'Jr'],
            ['birth_date' => '1985-01-02'], ['application' => $format],
        ] as $payload) {
            $this->postJson($url, $data + $payload)->assertUnprocessable()->assertJsonValidationErrors('application');
            $this->assertSame($before, $snapshot());
        }
        $this->post($url, $data + ['format' => $format])->assertSessionHasErrors('application');
        $this->postJson($url.'?format_reason=manual', $data)->assertUnprocessable();
        $this->postJson(route('membership-applications.review-decision', $id), [
            'decision' => 'returned', 'revision' => 0, 'decline_reason' => 'Check ID', 'identity' => $format,
        ])->assertUnprocessable();
        $this->assertSame($before, $snapshot());
        try {
            app(MembershipApplications::class)->verify($this->fo, $id, $data + ['format' => $format]);
            $this->fail('The service accepted a direct edit.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('application', $exception->errors());
        }
        $this->assertSame($before, $snapshot());
        $this->actingAs($this->formerFo)->postJson($url, $data)->assertNotFound();
        $this->assertSame($before, $snapshot());
        $this->actingAs($this->fo)->postJson($url, $data + ['rsbsa_number' => 'registry-2'])->assertOk();
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'first_name' => 'Test', 'status' => 'verified',
            'fishr_number' => 'new-registry', 'rsbsa_number' => 'registry-2']);
    }

    public function test_officer_review_without_formatting_verifies_or_requires_a_decision_reason(): void
    {
        $id = $this->lifecycleApplicant();
        $this->actingAs($this->fo)->postJson(route('membership-applications.verify', $id), [
            'revision' => 0, 'verified' => 1,
        ])->assertOk();
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'status' => 'verified', 'first_name' => 'Test']);
        $decision = ['decision' => 'declined', 'revision' => DB::table('membership_applications')->where('id', $id)->value('revision')];
        $url = route('membership-applications.review-decision', $id);
        $this->postJson($url, $decision)->assertUnprocessable();
        $this->postJson($url, $decision + ['decline_reason' => 'Outside the eligible area'])->assertOk();
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'status' => 'declined', 'decline_reason' => 'Outside the eligible area']);
    }

    public function test_assigned_officer_sees_only_the_tracking_reference_in_the_queue_and_review(): void
    {
        $id = $this->lifecycleApplicant();
        $number = 'AM-TR-20261226-000001';
        $hash = DB::table('membership_applications')->where('id', $id)->value('tracking_access_hash');
        $queue = route('field-officer.workspace.member-applications');
        $review = route('membership-applications.review', $id);
        $this->actingAs($this->fo);
        $this->get($queue)->assertDontSee('View tracking numbers');
        $this->get($review)->assertSee('View tracking numbers')->assertDontSee('Correct name formatting')
            ->assertDontSee('name="format', false)->assertSee('FishR number')->assertDontSee('FishR number (optional)')
            ->assertDontSee('rsbsa_number')->assertDontSee('RSBSA');
        foreach ([$queue, $review] as $url) {
            $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertSeeInOrder(['Test Returning', 'Application reference', $number])
                ->assertDontSee($hash, false)->assertDontSee(str_repeat('A', 32))->assertDontSee('tracking_access_hash');
        }
        $this->actingAs($this->formerFo)->get($queue)->assertOk()->assertDontSee($number);
        $this->get($review)->assertNotFound();
        $this->actingAs($this->admin)->get($review)->assertForbidden();
        $this->postJson(route('public.application.tracking.lookup'), ['tracking_number' => $number])->assertUnprocessable();

        $legacy = app(MembershipApplications::class)->submit($this->association->id, [
            'first_name' => 'Legacy', 'last_name' => 'Applicant', 'birth_date' => '1988-05-10', 'contact_email' => 'legacy@example.test',
        ])['id'];
        $this->actingAs($this->fo)->get($queue)->assertOk()->assertSee('Not recorded')->assertSee($number);
        $this->get(route('membership-applications.review', $legacy))->assertOk()->assertSee('Application reference: Not recorded')->assertDontSee($number);
    }

    private function submitTrackingApplicant(bool $repeat = false): array
    {
        $this->association->forceFill(['membership_applications_open' => true])->save();
        $municipality = $this->barangay->municipality_id;
        $association = $this->association->id;
        $this->post("/application/municipalities/{$municipality}/associations/{$association}/apply")->assertRedirect('/application/form');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII=');
        $payload = [
            'association_id' => $association, 'id_type' => 'PhilSys ID', 'first_name' => 'Synthetic', 'last_name' => 'Receipt',
            'birth_date' => '1985-05-10', 'sex' => 'Female', 'mobile' => '09123456789',
            'email' => 'receipt@example.test', 'municipality_id' => $municipality, 'barangay_id' => $this->barangay->id,
            'address' => 'Synthetic Street', 'livelihood' => 'Fishing', 'privacy_accepted' => '1',
            'id_front' => UploadedFile::fake()->createWithContent('front.png', $png),
            'documents' => [
                UploadedFile::fake()->createWithContent('photo.png', $png),
                UploadedFile::fake()->createWithContent('residency.pdf', '%PDF-1.4 synthetic'),
            ],
            'document_types' => [PublicApplicationRequirements::REQUIRED_PHOTO, PublicApplicationRequirements::REQUIRED_RESIDENCY],
        ];
        $this->withSession(MembershipEmailFixture::application($association, $payload['email']));
        $result = $this->postJson(route('public.application.store'), $payload)->assertCreated();
        if ($repeat) {
            $this->postJson(route('public.application.store'), $payload)->assertUnprocessable();
        }
        $record = DB::table('membership_applications')->where('reference', $result->json('reference'))->firstOrFail();

        return [$record->id, $result->json('tracking_number')];
    }

    public function test_applicant_self_receipts_follow_commits_and_have_private_links(): void
    {
        Mail::fake();
        $this->postJson(route('public.application.store'), [])->assertUnprocessable();
        Mail::assertNothingSent();
        DB::beginTransaction();
        $this->submitTrackingApplicant();
        Mail::assertNothingSent();
        DB::rollBack();
        $this->association->refresh();
        Mail::assertNothingSent();
        [$id, $number] = $this->submitTrackingApplicant(true);
        $mail = Mail::sent(AccountMessage::class)->sole();
        $this->assertTrue($mail->hasTo('receipt@example.test'));
        $this->assertSame('AssocMap | Membership Application Received', $mail->heading);
        $this->assertSame($this->association->name, $mail->receipt['association']);
        $this->assertSame($number, $mail->receipt['number']);
        $instant = DB::table('membership_applications')->where('id', $id)->value('submitted_at');
        $this->assertSame(Carbon::parse($instant)->tz('Asia/Manila')->format('F j, Y, g:i A').' (Philippine time)', $mail->receipt['submitted']);
        $this->assertSame(route('public.application.tracking'), $mail->link);
        $mail->assertSeeInHtml('Track My Application')->assertSeeInHtml($number)->assertSeeInText($number);
        $this->assertStringNotContainsString($number, $mail->link);
        $new = $this->replaceTrackingReceipt($id);
        $this->assertSame($new, Mail::sent(AccountMessage::class)->last()->receipt['number']);
        Mail::assertSentCount(2);
    }

    public function test_applicant_self_mail_failure_keeps_the_application_and_receipt(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Synthetic transport failure'));
        [$id, $number] = $this->submitTrackingApplicant();
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'status' => 'submitted']);
        $this->postJson(route('public.application.tracking.lookup'), ['tracking_number' => $number])->assertOk();
    }

    public function test_applicant_self_recovery_is_generic_and_cannot_authorize_other_actions(): void
    {
        Mail::fake();
        $id = $this->lifecycleApplicant();
        $this->membershipMeeting([$id], 2, true);
        $old = $this->trackApplicant()->json('context');
        $context = session('applicant_tracking');
        $url = route('applicant.send');
        $details = ['email' => 'returning@example.test', 'last_name' => 'Returning', 'birth_date' => '1985-01-01'];
        $this->post($url, ['email' => 'unknown@example.test'] + $details)->assertRedirect(route('applicant.show'));
        $this->get(route('applicant.show'))->assertOk()->assertSee('If your details match')->assertDontSee('unknown@example.test');
        Mail::assertNothingSent();
        $this->post($url, $details)->assertRedirect(route('applicant.show'));
        $this->get(route('applicant.show'))->assertOk()->assertSee('If your details match')->assertDontSee($details['email']);
        preg_match('/\d{8}/', Mail::sent(AccountMessage::class)->sole()->messageText, $code);
        $this->post(route('applicant.confirm'), ['code' => $code[0], 'version' => session('applicant_code.version')])->assertRedirect();
        $version = session('applicant_access.version');
        $this->postJson(route('applicant.act'), ['action' => 'withdraw', 'confirm' => 1, 'version' => $version])->assertForbidden();
        $this->postJson(route('applicant.act'), ['action' => 'receipt', 'version' => $version])->assertUnprocessable();
        $this->post(route('applicant.act'), ['action' => 'receipt', 'confirm' => 1, 'version' => $version])->assertOk();
        $next = Mail::sent(AccountMessage::class)->last()->receipt['number'];
        $this->withSession(['applicant_tracking' => $context])->postJson($url, ['action' => 'withdraw', 'context' => $old])->assertConflict();
        $this->postJson(route('public.application.tracking.lookup'), ['tracking_number' => $next])
            ->assertOk()->assertJsonPath('attendance.streak', 1)->assertJsonPath('status', 'submitted')->assertDontSee($next);
    }

    public function test_applicant_self_correction_code_cannot_withdraw_or_authorize_another_record(): void
    {
        Mail::fake();
        $id = $this->lifecycleApplicant();
        app(MembershipApplications::class)->decide($this->fo, $id, ['decision' => 'returned', 'revision' => 0, 'decline_reason' => 'Check address']);
        Mail::assertSent(AccountMessage::class, fn ($mail) => $mail->heading === 'Your membership application needs corrections'
            && ! str_contains($mail->messageText, 'Check address'));
        Mail::fake();
        $context = $this->trackApplicant()->assertJsonPath('actions', ['correct', 'withdraw'])->json('context');
        $this->post(route('applicant.send'), ['action' => 'correct', 'context' => $context])->assertRedirect();
        preg_match('/\d{8}/', Mail::sent(AccountMessage::class)->sole()->messageText, $code);
        $this->post(route('applicant.confirm'), ['code' => $code[0], 'version' => session('applicant_code.version')])->assertRedirect();
        $this->get(route('applicant.show'))->assertSee('Check address')->assertDontSee('Confirm Withdrawal');
        $this->postJson(route('applicant.act'), ['action' => 'withdraw', 'confirm' => 1, 'version' => session('applicant_access.version')])->assertForbidden();
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'status' => 'returned']);
    }

    public function test_applicant_self_verified_then_approved_keeps_new_account_claim_available(): void
    {
        $id = $this->lifecycleApplicant();
        $applications = app(MembershipApplications::class);
        $applications->verify($this->fo, $id, []);
        $context = $this->trackApplicant()->assertJsonPath('status', 'verified')
            ->assertJsonPath('actions', ['withdraw'])->json('context');
        foreach ([3, 2, 1] as $day) {
            $this->membershipMeeting([$id], $day, true);
        }
        $applications->recheckVerified($this->association->id, $this->fo);
        $this->postJson(route('applicant.send'), ['action' => 'withdraw', 'context' => $context])->assertConflict();
        $this->trackApplicant()->assertJsonPath('status', 'approved')
            ->assertJsonPath('account_access', 'claimable')->assertJsonPath('actions', ['link']);
    }

    public function test_applicant_self_otp_is_bound_to_session_action_and_exact_application(): void
    {
        Mail::fake();
        $id = $this->lifecycleApplicant();
        $context = $this->trackApplicant()->assertJsonPath('actions', ['withdraw'])->json('context');
        Mail::assertNothingSent();
        $send = route('applicant.send');
        $data = ['action' => 'withdraw', 'context' => $context];
        $this->postJson($send, $data + ['email' => 'other@example.test'])->assertUnprocessable();
        $this->postJson($send, ['action' => 'correct'] + $data)->assertForbidden();
        $this->post($send, $data)->assertRedirect();
        $challenge = session('applicant_code');
        $this->assertSame($id, $challenge['id']);
        $this->assertTrue(Mail::sent(AccountMessage::class)->sole()->hasTo('returning@example.test'));
        $this->post(route('applicant.resend'), ['version' => $challenge['version']])->assertRedirect();
        $proof = session('applicant_code');
        $this->assertNotSame($challenge['version'], $proof['version']);
        preg_match('/\d{8}/', Mail::sent(AccountMessage::class)->last()->messageText, $matches);
        $confirm = route('applicant.confirm');
        $this->postJson($confirm, ['version' => $challenge['version'], 'code' => $matches[0]])
            ->assertUnprocessable()->assertSessionHas('applicant_code.attempts', 0);
        $wrongCode = $matches[0] === '00000000' ? '00000001' : '00000000';
        $this->postJson($confirm, ['version' => $proof['version'], 'code' => $wrongCode])
            ->assertUnprocessable()->assertSessionHas('applicant_code.attempts', 1)->assertSessionMissing('applicant_access');
        $code = ['version' => $proof['version'], 'code' => $matches[0]];
        $this->post($confirm, $code)->assertRedirect();
        $this->postJson($confirm, $code)->assertUnprocessable();
        $grant = session('applicant_access');
        $this->assertSame('withdraw', $grant['action']);
        $this->postJson(route('applicant.act'), ['action' => 'receipt', 'version' => $grant['version'], 'confirm' => 1])->assertForbidden();
        $this->post(route('applicant.cancel'), ['version' => $grant['version']])->assertRedirect();
        $this->postJson(route('applicant.act'), ['action' => 'withdraw', 'version' => $grant['version'], 'confirm' => 1])->assertForbidden();
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'status' => 'submitted']);
    }

    public function test_applicant_self_rejects_other_tabs_expired_exhausted_and_stale_codes(): void
    {
        Mail::fake();
        $id = $this->lifecycleApplicant();
        $first = $this->trackApplicant()->json('context');
        [$other, $number] = $this->submitTrackingApplicant();
        $this->postJson(route('public.application.tracking.lookup'), ['tracking_number' => $number])->assertOk();
        $this->postJson(route('applicant.send'), ['action' => 'withdraw', 'context' => $first])->assertForbidden();
        $this->assertNotSame($other, $id);
        $this->post(route('applicant.send'), ['action' => 'withdraw', 'context' => $this->trackApplicant()->json('context')])->assertRedirect();
        $proof = session('applicant_code');
        preg_match('/\d{8}/', Mail::sent(AccountMessage::class)->last()->messageText, $matches);
        $code = ['version' => $proof['version'], 'code' => $matches[0]];
        foreach ([['attempts' => 5], ['expires' => now()->timestamp]] as $invalid) {
            $this->withSession(['applicant_code' => $invalid + $proof])->postJson(route('applicant.confirm'), $code)->assertUnprocessable();
        }
        DB::table('membership_applications')->where('id', $id)->increment('revision');
        $this->withSession(['applicant_code' => $proof])->postJson(route('applicant.confirm'), $code)->assertUnprocessable()->assertSessionMissing('applicant_access');
    }

    private function replaceTrackingReceipt(string $id): string
    {
        $grant = $this->applicantGrant($id);

        return app(ApplicantActions::class)->act($grant, ['action' => 'receipt', 'version' => $grant['version']]);
    }

    public function test_officer_tracking_numbers_preserve_the_exact_original_and_replacements(): void
    {
        [$id, $original] = $this->submitTrackingApplicant();
        $url = route('membership-applications.tracking-numbers', $id);
        $lookup = route('public.application.tracking.lookup');
        $this->postJson($lookup, ['tracking_number' => $original])->assertOk();
        $this->postJson($url)->assertUnauthorized();
        $this->actingAs($this->fo)->post($url)->assertOk()->assertSee($original)->assertSee('Original issued');
        $previous = $this->replaceTrackingReceipt($id);
        $current = $this->replaceTrackingReceipt($id);
        $this->post($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSeeInOrder(['Current tracking number', $current, 'No longer valid', $previous, 'Original issued', $original]);
        $this->postJson($lookup, ['tracking_number' => $current])->assertOk();
        foreach ([$original, $previous] as $inactive) {
            $this->postJson($lookup, ['tracking_number' => $inactive])->assertUnprocessable();
        }
        $this->get(route('field-officer.workspace.member-applications'))->assertOk()
            ->assertDontSee($url)->assertDontSee($current)->assertDontSee($original);
        $this->get(route('membership-applications.review', $id))->assertOk()
            ->assertSee($url)->assertDontSee($current)->assertDontSee($original);
        $this->actingAs($this->formerFo)->post($url)->assertNotFound()->assertDontSee($current);
        $this->actingAs($this->admin)->post($url)->assertForbidden()->assertDontSee($current);
        $this->actingAs($this->secretary)->post($url)->assertForbidden()->assertDontSee($current);
        $audit = DB::table('account_lifecycle_events')->where('application_id', $id)->where('action', 'application_tracking_viewed')->get();
        $this->assertCount(2, $audit);
        $this->assertSame($this->fo->id, $audit->first()->actor_id);
        $stored = DB::table('membership_applications')->find($id);
        foreach ([$original, $previous, $current] as $number) {
            $this->assertStringNotContainsString(substr($number, -32), $audit->toJson().$stored->encrypted_details.Crypt::decryptString($stored->encrypted_details));
        }
        $grant = $this->applicantGrant($id, 'withdraw');
        app(ApplicantActions::class)->act($grant, ['action' => 'withdraw', 'version' => $grant['version']]);
        DB::statement('SET CONSTRAINTS check_assignment_dates, check_association_dates DEFERRED');
        DB::table('field_assignments')->where('association_id', $this->association->id)->whereNull('ends_on')
            ->update(['ends_on' => $this->future()]);
        $this->association->forceFill(['membership_applications_open' => false, 'archived_at' => $this->future().' 12:00:00'])->save();
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->actingAs($this->fo)->post($url)->assertNotFound();
    }

    public function test_officer_tracking_numbers_do_not_reset_or_invent_legacy_receipts(): void
    {
        $id = $this->lifecycleApplicant();
        $url = route('membership-applications.tracking-numbers', $id);
        $hash = $this->applicantGrant($id)['receipt'];
        $this->actingAs($this->fo)->post($url)->assertOk()->assertSee('Full tracking number unavailable')
            ->assertDontSee($hash, false)->assertDontSee(str_repeat('A', 32));
        $this->assertSame($hash, $this->applicantGrant($id)['receipt']);
        $current = $this->replaceTrackingReceipt($id);
        $this->post($url)->assertOk()->assertSee($current)->assertSee('The original number and any earlier replacements are unavailable.');
    }

    public function test_public_tracker_explains_and_requires_the_complete_receipt(): void
    {
        $this->lifecycleApplicant();
        $reference = 'AM-TR-20261226-000001';
        $this->get(route('public.application.tracking'))->assertOk()
            ->assertSeeInOrder(['Back to application', 'Track Your Application', 'Tracking Number', 'Find Application', 'Lost your tracking number?', 'Keep your complete tracking number private.'])
            ->assertSee('type="text" name="tracking_number"', false)->assertSee(route('applicant.recover'));
        $lookup = route('public.application.tracking.lookup');
        $this->postJson($lookup, ['tracking_number' => $reference])->assertUnprocessable()
            ->assertExactJson(['message' => 'The tracking number is incorrect.']);
        $this->postJson($lookup, ['tracking_number' => $reference.'-'.str_repeat('A', 32)])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertDontSee($reference);
    }

    public function test_remaining_receipt_requires_proof_and_invalidates_old_number(): void
    {
        $id = $this->lifecycleApplicant();
        $this->get(route('applicant.show'))->assertOk();
        $this->postJson(route('applicant.confirm'), ['code' => '12345678'])->assertUnprocessable();
        Mail::fake();
        $this->post(route('applicant.send'), ['email' => 'returning@example.test', 'last_name' => 'Returning',
            'birth_date' => '1985-01-01', 'association' => $this->association->name])->assertSessionHasNoErrors();
        $challenge = session('applicant_code');
        $this->assertSame($id, $challenge['id']);
        $message = Mail::sent(AccountMessage::class)->sole()->messageText;
        $this->assertSame(1, preg_match('/\d{8}/', $message, $code));
        $this->post(route('applicant.confirm'), ['code' => $code[0], 'version' => $challenge['version']])->assertSessionHasNoErrors()->assertRedirect();
        $grant = session('applicant_access');
        $data = ['action' => 'receipt', 'confirm' => 1, 'version' => $grant['version']];
        $this->post(route('applicant.act'), $data)->assertOk()->assertSee('Save this replacement');
        $this->withSession(['applicant_code' => $challenge])->postJson(route('applicant.confirm'), ['code' => $code[0], 'version' => $challenge['version']])->assertUnprocessable();
        $this->withSession(['applicant_access' => $grant])->postJson(route('applicant.act'), $data)->assertConflict();
        $this->get(route('applicant.show'))->assertRedirect(route('applicant.show'))->assertSessionMissing('applicant_access');
        $this->postJson(route('public.application.tracking.lookup'), ['tracking_number' => 'AM-TR-20261226-000001-'.str_repeat('A', 32)])->assertUnprocessable();
    }

    public function test_remaining_withdrawal_reapplication_and_archive_locks(): void
    {
        $id = $this->lifecycleApplicant();
        $this->membershipMeeting([$id], 1, true);
        $data = ['first_name' => 'Test', 'last_name' => 'Returning', 'birth_date' => '1985-01-01', 'contact_email' => 'other@example.test'];
        $service = app(MembershipApplications::class);
        $this->membershipValidation(fn () => $service->submit($this->association->id, $data), 'application');
        try {
            DB::transaction(fn () => DB::table('associations')->where('id', $this->association->id)->update(['archived_at' => now()]));
            $this->fail('Unresolved applications must block archival');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }
        $grant = $this->applicantGrant($id, 'withdraw');
        $payload = ['version' => $grant['version'], 'action' => 'withdraw', 'confirm' => 1];
        $this->postJson(route('applicant.act'), $payload)->assertForbidden();
        $this->withSession(['applicant_access' => $grant])->post(route('applicant.act'), $payload)->assertOk();
        $this->withSession(['applicant_access' => $grant])->postJson(route('applicant.act'), $payload)->assertConflict();
        $data['contact_email'] = 'returning@example.test';
        $fresh = $service->submit($this->association->id, $data)['id'];
        $this->assertSame(0, $service->fieldOfficerReview($this->fo, $fresh)->attendance_streak);
        $this->assertSame(1, DB::table('meeting_attendance')->where('application_id', $id)->count());
        $service->decide($this->fo, $fresh, ['decision' => 'declined', 'revision' => 0, 'decline_reason' => 'Not eligible']);
        $this->assertNotSame($fresh, $service->submit($this->association->id, $data)['id']);
    }

    public function test_remaining_final_attendance_requires_review_and_preserves_grant(): void
    {
        $id = $this->lifecycleApplicant();
        $this->membershipMeeting([$id], 3, true);
        $this->membershipMeeting([$id], 2, true);
        $meeting = $this->membershipMeeting([], 1, true);
        $service = app(MembershipApplications::class);
        $this->assertSame('verified', $service->verify($this->fo, $id, [])['status']);
        $url = route('member.meetings.correction', [$this->association, $meeting]);
        $data = ['application_id' => $id, 'present' => 1, 'reason' => 'Signed register checked'];
        $this->actingAs($this->fo)->postJson($url, $data)->assertForbidden();
        $this->actingAs($this->secretary)->get(route('member.meetings', [$this->association, 'meeting' => $meeting]))->assertOk()->assertSee('Request change to present');
        $this->post($url, $data)->assertRedirect();
        $this->postJson($url, $data)->assertConflict();
        $query = DB::table('attendance_corrections')->where('application_id', $id)->orderByDesc('requested_at');
        $first = $query->first()->id;
        $decide = fn ($key) => route('field-officer.corrections.decide', [$this->association, $key]);
        $approve = ['decision' => 'approved', 'reason' => 'Confirmed'];
        $this->actingAs($this->formerFo)->postJson($decide($first), $approve)->assertNotFound();
        $this->actingAs($this->fo)->get(route('field-officer.corrections', $this->association))->assertOk()->assertSee('Signed register checked');
        $this->post($decide($first), $approve)->assertRedirect();
        $this->postJson($decide($first), $approve)->assertConflict();
        $member = $service->fieldOfficerReview($this->fo, $id)->membership_id;
        $this->assertNotNull($member);
        $this->actingAs($this->secretary)->post($url, ['latest' => $first, 'present' => 0] + $data)->assertRedirect();
        $next = $query->first()->id;
        $this->actingAs($this->fo)->post($decide($next), $approve)->assertRedirect();
        $this->assertSame($member, $query->first()->review_membership_id);
        $this->assertSame(0, $service->fieldOfficerReview($this->fo, $id)->attendance_streak);
        $this->assertDatabaseHas('memberships', ['id' => $member, 'ended_on' => null]);
        $this->post($decide($next), ['decision' => 'reviewed', 'reason' => 'Retain and document'])->assertRedirect();
        $this->assertSame($this->fo->id, $query->first()->reviewed_by);
        $this->actingAs($this->secretary)->post($url, ['latest' => $next] + $data)->assertRedirect();
        $declined = $query->first()->id;
        $this->actingAs($this->fo)->post($decide($declined), ['decision' => 'declined', 'reason' => 'No supporting signature'])->assertRedirect();
        $this->assertSame('declined', $query->first()->decision);
        $this->assertSame(0, $service->fieldOfficerReview($this->fo, $id)->attendance_streak);
        $this->assertDatabaseHas('memberships', ['id' => $member, 'ended_on' => null]);
    }

    public function test_remaining_assisted_recovery_requires_new_mailbox_and_revokes_old_links(): void
    {
        Mail::fake();
        $owner = User::factory()->create(['status' => 'suspended', 'membership_access_revoked_at' => now()]);
        $old = $owner->email;
        $data = ['user_id' => $owner->id, 'identity_checked' => 1, 'reason' => 'Records checked', 'replacement' => 'replacement@example.test'];
        $this->actingAs($this->fo)->postJson(route('admin.recovery'), $data)->assertForbidden();
        $this->actingAs($this->admin)->postJson(route('admin.recovery'), ['user_id' => $this->admin->id] + $data)->assertForbidden();
        $this->post(route('admin.recovery'), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($old, $owner->fresh()->email);
        $link = Mail::sent(AccountMessage::class, fn ($mail) => $mail->heading === 'Verify your replacement mailbox')->sole()->link;
        $this->get($link)->assertOk();
        $reset = ['password' => 'new-synthetic-password', 'password_confirmation' => 'new-synthetic-password'];
        $this->post($link, $reset)->assertRedirect(route('account.login'));
        $this->post($link, $reset)->assertNotFound();
        $owner->refresh();
        $this->assertSame($data['replacement'], $owner->email);
        $this->assertNotNull($owner->email_verified_at);
        $this->assertFalse($owner->is_active);
        $this->assertNotNull($owner->membership_access_revoked_at);
        $this->assertTrue(Hash::check($reset['password'], $owner->password));
        $this->assertDatabaseHas('account_lifecycle_events', ['actor_id' => $this->admin->id, 'user_id' => $owner->id, 'action' => 'recovery_completed']);
    }

    public function test_remaining_cancel_pending_invalidates_decision_and_preserves_roster(): void
    {
        Mail::fake();
        $member = $this->membershipRecord($this->association);
        $claims = app(MembershipClaims::class);
        $pending = $this->activationFixture($member, 'manual', 'unused@example.test');
        $claims->requestManualActivation($pending, true);
        $data = ['email' => $pending['email'], 'password' => 'synthetic password', 'birth_date' => '1985-01-01', 'reason' => 'Wrong email', 'action' => 'restart'];
        $url = route('recovery.cancelActivation');
        $this->postJson($url, ['password' => 'wrong'] + $data)->assertUnprocessable();
        $this->post($url, $data)->assertRedirect(route('account.signup'));
        $this->assertNull($member->fresh()->user_id);
        $this->assertDatabaseMissing('users', ['email' => $pending['email']]);
        $this->membershipValidation(fn () => $claims->requestManualActivation($pending, true), 'activation');
        $fresh = $this->activationFixture($member->fresh(), 'manual', $pending['email']);
        $claims->requestManualActivation($fresh, true);
        $this->actingAs($this->admin)->postJson(route('admin.claims.activations.approve', $member), ['request_id' => $pending['request_id']])->assertStatus(409);
        $this->post(route('admin.activations.cancel', $member), ['request_id' => $fresh['request_id'], 'reason' => 'Confirmed abandoned', 'identity_checked' => 1])->assertRedirect();
        $this->assertNull($member->fresh()->user_id);
    }

    public function test_remaining_invitation_correction_and_release_only_affect_pending_accounts(): void
    {
        Mail::fake();
        $service = app(FieldOfficerInvitations::class);
        $service->invite($this->admin, 'incorrect@example.test');
        $former = DB::table('field_officer_invitations')->where('email', 'incorrect@example.test')->first();
        $url = route('admin.invitations.correct', $former->id);
        $data = ['email' => 'correct@example.test', 'reason' => 'Typo', 'revision' => 0];
        $this->actingAs($this->fo)->patchJson($url, $data)->assertForbidden();
        $this->actingAs($this->admin)->patch($url, $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->patchJson($url, $data)->assertNotFound();
        $this->assertDatabaseHas('field_officer_invitations', ['id' => $former->id, 'token_hash' => null]);
        $new = DB::table('field_officer_invitations')->where('email', $data['email'])->first();
        $this->assertSame($former->user_id, $new->user_id);
        $this->deleteJson(route('admin.invitations.revoke', $new->id))->assertUnprocessable();
        $this->deleteJson(route('admin.invitations.revoke', $new->id), ['reason' => 'Cancelled', 'revision' => 1])->assertConflict();
        $this->delete(route('admin.invitations.revoke', $new->id), ['reason' => 'Cancelled', 'revision' => 0])->assertRedirect();
        $this->assertDatabaseMissing('users', ['email' => $data['email']]);
        $this->assertDatabaseHas('users', ['id' => $former->user_id, 'status' => 'suspended']);
        $service->invite($this->admin, $data['email']);
        $this->assertDatabaseHas('users', ['email' => $data['email'], 'status' => 'invited']);
    }

    public function test_remaining_history_is_atomic_private_and_immutable(): void
    {
        $id = $this->lifecycleApplicant();
        $events = DB::table('account_lifecycle_events')->where('application_id', $id);
        DB::beginTransaction();
        try {
            app(MembershipApplications::class)->decide($this->fo, $id, ['decision' => 'returned', 'revision' => 0, 'decline_reason' => 'Replace photo']);
            $this->assertSame(2, $events->count());
        } finally {
            DB::rollBack();
        }
        $this->assertSame(1, $events->count());
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'status' => 'submitted', 'revision' => 0]);
        $this->assertStringNotContainsString('example.test', json_encode($events->first()));
        try {
            DB::transaction(fn () => $events->update(['action' => 'changed']));
            $this->fail('Audit entries must be immutable');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }
    }

    public function test_remaining_sms_recovery_endpoints_and_unassisted_legacy_tokens_are_disabled(): void
    {
        Mail::fake();
        Http::fake();
        $token = bin2hex(random_bytes(32));
        $owner = User::factory()->create(['verified_recovery_phone' => Crypt::encryptString('+639123456789')]);
        $owner->forceFill([
            'recovery_hash' => hash('sha256', $token),
            'recovery_request' => Crypt::encryptString(json_encode([
                'actor' => null, 'actor_version' => null, 'version' => $owner->access_version,
                'email' => 'replacement@example.test', 'expires' => now()->addMinutes(10)->timestamp, 'role' => $owner->role->value,
            ], JSON_THROW_ON_ERROR)),
        ])->save();
        $this->withSession(['recovery_sms' => ['id' => $owner->id]])->get(route('recovery.show'))->assertOk()
            ->assertDontSee('SMS')->assertSee('Contact a system administrator')->assertSee(route('account.password.forgot'));
        $this->post('/account/recovery/send', ['email' => $owner->email])->assertNotFound();
        $this->post('/account/recovery/verify', ['code' => '12345678', 'replacement' => 'second@example.test'])->assertNotFound();
        $this->post(route('recovery.apply', $token), ['password' => 'synthetic replacement', 'password_confirmation' => 'synthetic replacement'])->assertNotFound();
        $this->assertSame($owner->email, $owner->fresh()->email);
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }
}
