<?php

namespace Tests\ProjectPhase2A;

use App\Models\AccountStatus;
use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\Membership;
use App\Models\User;
use App\Services\AssociationMeetings;
use App\Services\AssociationOfficerService;
use App\Services\AssociationRosterService;
use App\Services\MembershipApplications;
use App\Services\MembershipClaims;
use App\Services\MembershipEligibility;
use App\Support\PublicApplicationRequirements;
use App\Support\RosterIdentity;
use App\Support\UuidRecord;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\MembershipEmailFixture;

trait SingleActiveMembershipScenarios
{
    public function test_single_active_membership_checks_periods_identifiers_and_corrections(): void
    {
        $other = $this->membershipOtherAssociation();
        $account = User::factory()->create();
        $historical = $this->membershipRecord($this->association, [
            'user_id' => $account->id, 'fishr_number' => 'FishR-001', 'rsbsa_number' => 'RSBSA-002',
            'first_name' => 'Josélito', 'last_name' => 'Dela Cruz', 'contact_email' => 'past@example.test',
            'joined_on' => $this->yesterday, 'ended_on' => $this->today,
        ]);
        $current = $this->membershipRecord($other, [
            'user_id' => $account->id, 'fishr_number' => 'fishr-001', 'rsbsa_number' => 'rsbsa-002',
            'first_name' => 'Joselito', 'last_name' => 'Dela Cruz', 'contact_email' => 'new@example.test',
        ]);
        $this->assertSame($this->today, $historical->fresh()->ended_on->toDateString());
        $this->actingAs($account)->get(route('member.index'))->assertOk()->assertSee($other->name);
        $this->get(route('member.associations.show', $this->association))->assertNotFound();

        $examples = [
            ['user_id' => $account->id],
            ['fishr_number' => 'FISHR-001'],
            ['rsbsa_number' => 'RSBSA-002'],
            ['first_name' => 'José-lito', 'last_name' => 'Dela Cruz', 'contact_email' => 'different@example.test'],
        ];
        foreach ($examples as $identity) {
            $this->membershipValidation(
                fn () => $this->membershipRecord($this->association, $identity + ['joined_on' => $this->future()]),
                'membership', MembershipEligibility::OVERLAP,
            );
        }

        $different = $this->membershipRecord($this->association, [
            'first_name' => 'Joselito', 'last_name' => 'Dela Cruz', 'birth_date' => '1978-09-27',
            'contact_email' => 'new@example.test',
        ]);
        $different->forceFill(['last_name' => 'Delacruz'])->save();
        $this->membershipValidation(
            fn () => $different->forceFill(['rsbsa_number' => 'RSBSA-002'])->save(),
            'membership', MembershipEligibility::OVERLAP,
        );
        $this->membershipValidation(
            fn () => $current->forceFill(['joined_on' => $this->yesterday])->save(),
            'membership', MembershipEligibility::OVERLAP,
        );
        $this->membershipValidation(
            fn () => $historical->forceFill(['ended_on' => null])->save(),
            'membership', MembershipEligibility::OVERLAP,
        );
        $this->assertNull($different->fresh()->rsbsa_number);
        $this->assertSame($this->today, $historical->fresh()->ended_on->toDateString());

        $scheduled = $this->membershipRecord($this->association, ['joined_on' => $this->future(), 'fishr_number' => 'future-fishr']);
        $this->membershipValidation(
            fn () => $this->membershipRecord($other, ['fishr_number' => $scheduled->fishr_number]),
            'membership', MembershipEligibility::OVERLAP,
        );
    }

    public function test_single_active_membership_rechecks_the_pending_csv_and_keeps_staff_and_officer_scope(): void
    {
        $other = $this->membershipOtherAssociation();
        $other->forceFill(['initial_roster_pending' => true])->save();
        $eligible = $this->membershipRecord($this->association);
        $officers = app(AssociationOfficerService::class);
        try {
            $officers->changePosition($this->admin, $other, $eligible->id, AssociationPosition::President, app(AssociationOfficerService::class)->rosterRevision($other));
            $this->fail('A different association roster entry was used.');
        } catch (NotFoundHttpException) {
            $this->assertDatabaseMissing('officer_terms', ['membership_id' => $eligible->id]);
        }
        $officers->changePosition($this->admin, $this->association, $eligible->id, AssociationPosition::President, app(AssociationOfficerService::class)->rosterRevision($this->association));
        $this->assertDatabaseHas('officer_terms', ['membership_id' => $eligible->id, 'position' => 'president']);

        $header = implode(',', array_keys(AssociationRosterService::COLUMNS));
        $rows = [$header];
        for ($index = 1; $index <= 15; $index++) {
            $rows[] = "Imported{$index},,Surname{$index},,,FISHR-CSV-{$index},,,,1980-01-01,,Member";
        }
        $this->actingAs($this->fo);
        $previewUrl = route('field-officer.associations.roster.preview', $other);
        $preview = $this->post($previewUrl, ['members_csv' => UploadedFile::fake()->createWithContent('members.csv', implode("\n", $rows))])
            ->assertOk()->assertViewHas('validCount', 15);
        $existing = $this->membershipRecord($this->association, ['fishr_number' => 'fishr-csv-1']);
        $this->post(route('field-officer.associations.roster.store', $other), [
            'draft' => $preview->viewData('draftToken'),
            'selection' => json_encode(['approved_rows' => range(2, 16), 'reviewed_rows' => [2], 'president_row' => null]),
        ])->assertUnprocessable()->assertSee(MembershipEligibility::OVERLAP);
        $this->post($previewUrl, ['members_csv' => UploadedFile::fake()->createWithContent('members.csv', implode("\n", $rows))])
            ->assertOk()->assertViewHas('validCount', 14)->assertSee(MembershipEligibility::OVERLAP);
        $this->assertDatabaseMissing('memberships', ['association_id' => $other->id, 'first_name' => 'Imported1']);
        $this->assertNull($existing->user_id);
        $this->get(route('field-officer.workspace.timeline'))->assertOk()->assertSee($other->name)->assertSee($this->association->name);

        $existing->forceFill(['joined_on' => $this->yesterday, 'ended_on' => $this->today])->save();
        $rows[2] = 'Imported1,,Surname1,,,FISHR-CSV-2,,,,1981-01-01,,Member';
        $distinct = $this->post($previewUrl, ['members_csv' => UploadedFile::fake()->createWithContent('members.csv', implode("\n", $rows))])
            ->assertOk()->assertViewHas('validCount', 15)->assertViewHas('reviewCount', 2);
        $this->post(route('field-officer.associations.roster.store', $other), [
            'draft' => $distinct->viewData('draftToken'),
            'selection' => json_encode(['approved_rows' => range(2, 16), 'reviewed_rows' => [2, 3], 'president_row' => null]),
        ])->assertRedirect(route('field-officer.associations.show', $other));
        $this->assertSame(2, Membership::query()->where('association_id', $other->id)->where('first_name', 'Imported1')->count());
    }

    public function test_single_active_membership_rechecks_application_approval_and_continues_meeting_finalization(): void
    {
        $other = $this->membershipOtherAssociation();
        $president = User::factory()->create();
        $this->assignOfficer($this->association, $president, $this->today, position: 'president');
        $this->association->forceFill(['membership_applications_open' => true])->save();
        $service = app(MembershipApplications::class);
        $blocked = ['first_name' => 'Existing', 'last_name' => 'Applicant', 'birth_date' => '1990-01-01', 'contact_email' => 'applicant@example.test', 'consent' => true];
        $clean = ['first_name' => 'Eligible', 'contact_email' => 'eligible@example.test'] + $blocked;
        $blockedId = $service->submit($this->association->id, $blocked)['id'];
        $cleanId = $service->submit($this->association->id, $clean)['id'];
        $verificationId = $service->submit($this->association->id, ['first_name' => 'For verification', 'contact_email' => 'verify@example.test'] + $blocked)['id'];
        $this->actingAs($this->fo);
        foreach ([$blockedId, $cleanId] as $id) {
            $this->postJson(route('membership-applications.verify', $id), ['verified' => true])->assertOk()->assertJsonPath('status', 'verified');
        }
        $this->membershipRecord($other, ['contact_email' => 'roster@example.test', 'rsbsa_number' => 'Late-RSBSA'] + collect($blocked)->only(['first_name', 'last_name', 'birth_date'])->all());
        $this->postJson(route('membership-applications.verify', $verificationId), ['verified' => true, 'rsbsa_number' => 'late-rsbsa'])
            ->assertUnprocessable()->assertJsonPath('errors.application.0', MembershipEligibility::OVERLAP);
        $this->membershipValidation(
            fn () => $service->submit($this->association->id, ['contact_email' => 'another@example.test'] + $blocked),
            'application', MembershipEligibility::PUBLIC_UNAVAILABLE,
        );
        $decide = route('membership-applications.decide', $blockedId);
        $decision = ['decision' => 'approved'];
        $this->actingAs($president)->postJson($decide, $decision)->assertForbidden();

        DB::table('membership_applications')->whereIn('id', [$blockedId, $cleanId])
            ->update(['consented_at' => AssociationMeetings::databaseInstant(now()->subDays(8)), 'submitted_at' => AssociationMeetings::databaseInstant(now()->subDays(8))]);
        foreach ([6, 5, 4] as $daysAgo) {
            $this->membershipMeeting([$blockedId, $cleanId], $daysAgo, finalized: true);
        }
        $this->postJson($decide, $decision)->assertForbidden();
        $meeting = $this->membershipMeeting([$blockedId, $cleanId], 3);
        $this->actingAs($this->secretary)->patchJson(route('member.meetings.decide', [$this->association, $meeting]), $this->meetingSnapshot($meeting) + ['status' => 'finalized'])
            ->assertNoContent();
        $this->assertDatabaseHas('association_meetings', ['id' => $meeting, 'status' => 'finalized']);
        $this->assertDatabaseHas('membership_applications', ['id' => $blockedId, 'status' => 'verified', 'membership_id' => null]);
        $this->assertDatabaseHas('membership_applications', ['id' => $cleanId, 'status' => 'approved', 'acceptance_method' => 'automatic']);
        $this->assertDatabaseMissing('memberships', ['association_id' => $this->association->id, 'first_name' => 'Existing']);
    }

    public function test_single_active_membership_rechecks_signed_claim_before_linking(): void
    {
        $owner = User::factory()->create();
        $other = $this->membershipOtherAssociation();
        $member = $this->membershipRecord($other, ['contact_email' => $owner->email]);
        $token = bin2hex(random_bytes(32));
        $claim = UuidRecord::insert(DB::table('membership_claims'), [
            'association_id' => $other->id, 'membership_id' => $member->id,
            'requested_by' => $owner->id, 'approved_by' => $this->admin->id,
            'first_name' => $member->first_name, 'last_name' => $member->last_name,
            'email' => $owner->email, 'review_reason' => 'Synthetic approval',
            'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(),
        ]);
        $this->membershipRecord($this->association, ['user_id' => $owner->id, 'joined_on' => $this->future()]);
        $url = route('account.claim.complete', $token);
        $this->actingAs($owner)->from($url)->post($url)->assertSessionHasErrors(['claim' => 'This claim could not be linked. Contact your association.']);
        $this->assertDatabaseHas('membership_claims', ['id' => $claim, 'completed_at' => null]);
        $this->assertNull($member->fresh()->user_id);
    }

    public function test_single_active_membership_public_submission_rejects_privately_and_discards_uploads(): void
    {
        $other = $this->membershipOtherAssociation();
        $this->association->forceFill(['membership_applications_open' => true])->save();
        $member = $this->membershipRecord($other, ['first_name' => 'Mária', 'last_name' => 'Synthetic Applicant']);
        $municipality = $this->barangay->municipality_id;
        $association = $this->association->id;
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII=');
        $this->post("/application/municipalities/{$municipality}/associations/{$association}/apply")->assertRedirect('/application/form');
        $this->withSession(MembershipEmailFixture::application($association, 'public@example.test'));
        $this->postJson(route('public.application.store'), [
            'association_id' => $association, 'id_type' => 'PhilSys ID', 'first_name' => 'Maria', 'last_name' => $member->last_name,
            'birth_date' => $member->birth_date->toDateString(), 'sex' => 'Female', 'mobile' => '09123456789',
            'email' => 'public@example.test', 'municipality_id' => $municipality, 'barangay_id' => $this->barangay->id,
            'address' => 'Synthetic Street', 'livelihood' => 'Fishing', 'privacy_accepted' => '1',
            'id_front' => UploadedFile::fake()->createWithContent('front.png', $png),
            'documents' => [
                UploadedFile::fake()->createWithContent('photo.png', $png),
                UploadedFile::fake()->createWithContent('residency.pdf', '%PDF-1.4 synthetic'),
            ],
            'document_types' => [PublicApplicationRequirements::REQUIRED_PHOTO, PublicApplicationRequirements::REQUIRED_RESIDENCY],
        ])->assertUnprocessable()->assertJsonPath('errors.application.0', MembershipEligibility::PUBLIC_UNAVAILABLE)
            ->assertDontSee($other->name)->assertDontSee($member->id);
        $this->assertDatabaseMissing('membership_applications', ['contact_email' => 'public@example.test']);
        $this->assertSame([], Storage::disk('local')->allFiles('membership-applications'));
    }

    public function test_single_active_membership_requires_authorized_distinct_person_review(): void
    {
        $this->association->forceFill(['membership_applications_open' => true])->save();
        $name = ['first_name' => 'Possibly', 'last_name' => 'Distinct'];
        $this->membershipRecord($this->membershipOtherAssociation(), $name + ['birth_date' => null]);
        $id = app(MembershipApplications::class)->submit($this->association->id, $name + [
            'birth_date' => '1990-01-01', 'contact_email' => 'distinct@example.test', 'consent' => true,
        ])['id'];
        $url = route('membership-applications.verify', $id);
        $details = ['verified' => true, 'distinct_identity_reviewed' => '1'];
        $this->actingAs($this->formerFo)->postJson($url, $details)->assertNotFound();
        $this->actingAs($this->fo)->postJson($url, ['verified' => true])->assertUnprocessable()
            ->assertJsonPath('errors.application.0', MembershipEligibility::REVIEW);

        if (! Schema::hasColumn('membership_applications', 'distinct_identity_review')) {
            $this->postJson($url, $details)->assertUnprocessable()
                ->assertJsonPath('errors.application.0', 'Distinct identity review requires the membership policy database update.');

            return;
        }
        $this->postJson($url, $details)->assertOk()->assertJsonPath('status', 'verified');
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'verified_by' => $this->fo->id]);
        $review = DB::table('membership_applications')->where('id', $id)->value('distinct_identity_review');
        $this->assertNotNull($review);

        UuidRecord::insert(DB::table('memberships'), $name + RosterIdentity::columns($name) + [
            'association_id' => $this->membershipOtherAssociation()->id,
            'joined_on' => $this->today,
        ]);
        $this->postJson($url, ['verified' => true])->assertUnprocessable()
            ->assertJsonPath('errors.application.0', MembershipEligibility::REVIEW);
        $this->assertSame($review, DB::table('membership_applications')->where('id', $id)->value('distinct_identity_review'));

        $submission = AssociationMeetings::databaseInstant(now()->subDays(7));
        DB::table('membership_applications')->where('id', $id)
            ->update(['consented_at' => $submission, 'submitted_at' => $submission]);
        foreach ([6, 5, 4] as $daysAgo) {
            $this->membershipMeeting([$id], $daysAgo, finalized: true);
        }
        $this->postJson($url, $details)->assertConflict();
        $this->postJson($url, ['revision' => 1] + $details)->assertOk()->assertJsonPath('status', 'approved');
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'acceptance_method' => 'automatic']);
        $this->assertNotSame($review, DB::table('membership_applications')->where('id', $id)->value('distinct_identity_review'));
    }

    public function test_single_active_membership_serializes_eligibility_on_independent_postgresql_sessions(): void
    {
        $competitor = app('db.factory')->make(DB::connection()->getConfig(), 'membership-lock-test');
        try {
            $target = $competitor->selectOne('SELECT current_database() AS db, host(inet_server_addr()) AS host, inet_server_port() AS port, pg_backend_pid() AS pid');
            $this->assertSame(['assocmap_phase1_test', '127.0.0.1', 55433], [$target->db, $target->host, (int) $target->port]);
            $this->assertNotSame($target->pid, DB::scalar('SELECT pg_backend_pid()'));
            app(MembershipEligibility::class)->lockWrites();
            $this->assertFalse($competitor->scalar('SELECT pg_try_advisory_xact_lock(1095978320, 1)'));
        } finally {
            $competitor->disconnect();
        }
    }

    public function test_single_active_membership_rechecks_otp_and_manual_activation_and_admin_approval(): void
    {
        $exclusionsInstalled = Schema::hasColumn('membership_applications', 'distinct_identity_review');
        $other = $this->membershipOtherAssociation();
        $claims = app(MembershipClaims::class);
        $otpMember = $this->membershipRecord($this->association, ['contact_email' => 'otp@example.test']);
        $manualMember = $this->membershipRecord($this->association);
        $pendingMember = $this->membershipRecord($this->association);
        $otp = $this->activationFixture($otpMember, 'email', 'otp@example.test');
        $manual = $this->activationFixture($manualMember, 'manual', 'manual@example.test');
        $pending = $this->activationFixture($pendingMember, 'manual', 'pending@example.test');
        $claims->requestManualActivation($pending, false);
        $pendingOwner = $pendingMember->fresh()->user_id;
        $this->assertNotNull($pendingOwner);
        $code = '123456';
        DB::table('membership_activations')->insert([
            'membership_id' => $otpMember->id, 'request_id' => $otp['request_id'], 'stage' => 'email',
            'code_hash' => hash_hmac('sha256', $otp['request_id'].':'.$code, config('app.key')),
            'sent_at' => now(), 'expires_at' => now()->addMinute(),
        ]);

        foreach ([$otpMember, $manualMember, $pendingMember] as $member) {
            $person = $member->only(['first_name', 'last_name', 'birth_date', 'identity_key', 'canonical_identity']);
            $record = $person + [
                'association_id' => $other->id, 'joined_on' => $this->today,
            ];
            if ($exclusionsInstalled) {
                try {
                    DB::transaction(fn () => UuidRecord::insert(DB::table('memberships'), $record));
                    $this->fail('The native exclusion allowed an overlapping identity.');
                } catch (QueryException $exception) {
                    $this->assertSame('23P01', $exception->errorInfo[0]);
                    $this->assertStringContainsString('memberships_identity_overlap_roster', $exception->errorInfo[2]);
                }

                // Same name and birth date with a different canonical key requires application review.
                $record['middle_name'] = 'Different';
                $record = array_replace($record, RosterIdentity::columns($record));
            }
            UuidRecord::insert(DB::table('memberships'), $record);
        }
        $this->membershipValidation(fn () => $claims->verifyActivationCode($otp, $code), 'activation');
        $this->membershipValidation(fn () => $claims->requestManualActivation($manual, false), 'activation');
        $this->membershipValidation(
            fn () => $claims->reviewActivation($this->admin, $pendingMember->id, approve: true),
            'activation', $exclusionsInstalled ? MembershipEligibility::REVIEW : MembershipEligibility::OVERLAP,
        );
        $this->assertNull($otpMember->fresh()->user_id);
        $this->assertNull($manualMember->fresh()->user_id);
        $this->assertSame($pendingOwner, $pendingMember->fresh()->user_id);
        $this->assertSame(AccountStatus::Invited, User::findOrFail($pendingOwner)->status);
        $this->assertDatabaseHas('membership_activations', ['membership_id' => $pendingMember->id, 'pending_approval' => true]);
    }

    private function membershipOtherAssociation(): Association
    {
        return Association::findOrFail(DB::table('memberships')->where('user_id', $this->otherSecretary->id)->value('association_id'));
    }

    private function membershipRecord(Association $association, array $attributes = []): Membership
    {
        $member = new Membership;
        $member->forceFill($attributes + [
            'association_id' => $association->id, 'first_name' => 'Person '.Str::ulid(), 'last_name' => 'Synthetic',
            'birth_date' => '1985-01-01', 'joined_on' => $this->today,
        ])->save();

        return $member;
    }

    private function membershipValidation(callable $operation, string $field, ?string $message = null): void
    {
        try {
            $operation();
            $this->fail('The membership operation should have failed eligibility validation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
            if ($message !== null) {
                $this->assertSame($message, $exception->errors()[$field][0]);
            }
        }
    }

    private function membershipMeeting(array $applications, int $daysAgo, bool $finalized = false): string
    {
        $id = UuidRecord::insert(DB::table('association_meetings'), [
            'association_id' => $this->association->id, 'title' => 'Qualifying meeting '.$daysAgo,
            'starts_at' => AssociationMeetings::databaseInstant(now()->subDays($daysAgo)),
            'status' => $finalized ? 'finalized' : 'scheduled',
            'recorded_by' => $this->secretary->id, 'finalized_by' => $finalized ? $this->secretary->id : null,
            'finalized_at' => $finalized ? AssociationMeetings::databaseInstant(now()->subDays($daysAgo)->addHour()) : null,
        ]);
        foreach ($applications as $applicationId) {
            UuidRecord::insert(DB::table('meeting_attendance'), [
                'association_id' => $this->association->id, 'meeting_id' => $id,
                'application_id' => $applicationId, 'recorded_by' => $this->secretary->id,
            ]);
        }

        return $id;
    }

    private function activationFixture(Membership $member, string $channel, string $email): array
    {
        $person = $member->getAttributes();
        $this->assertSame(RosterIdentity::key($person), $member->identity_key);

        return app(MembershipClaims::class)->matchActivation($person) + [
            'channel' => $channel, 'email' => $email, 'password_hash' => bcrypt('synthetic password'),
        ];
    }
}
