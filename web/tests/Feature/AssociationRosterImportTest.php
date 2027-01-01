<?php

namespace Tests\Feature;

use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\Membership;
use App\Models\User;
use App\Services\AssociationRosterService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\AssociationEstablishmentTestCase;
use Tests\Support\UuidFixtures;

class AssociationRosterImportTest extends AssociationEstablishmentTestCase
{
    public function test_email_warnings_do_not_block_import_or_flag_blank_contacts(): void
    {
        $rows = $this->roster();
        $rows[0]['contact_email'] = ' Household@example.test ';
        $rows[1]['contact_email'] = 'household@example.test';
        $rows[2]['contact_email'] = $this->admin->email;
        $preview = $this->preview($rows);
        $this->assertSame([true, true, true, false, false], array_slice(array_column($preview['rows'], 'email_warning'), 0, 5));
        $this->assertCount(15, $preview['approved']);
        $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 2)->assertRedirect();
        $this->assertDatabaseCount('memberships', 15);
        $member = Membership::where('first_name', 'Member1')->sole();
        $url = route('admin.associations.members.edit', [$member->association_id, $member]);
        $this->get($url)->assertOk()->assertSee('Shared or registered email.');
        $this->patch(route('admin.associations.members.update', [$member->association_id, $member]), [
            'contact_email' => 'unique@example.test',
        ])->assertRedirect($url);
        $this->get($url)->assertDontSee('Shared or registered email.');
    }

    public function test_csv_assigns_officers_and_audits_the_committed_roster(): void
    {
        Log::spy();
        $rows = $this->roster();
        foreach (['  PRESIDENT ', 'vice PRESIDENT', 'Secretary', 'Treasurer', ' member ', '   '] as $index => $position) {
            $rows[$index]['position'] = $position;
        }
        $rows[0]['suffix'] = '  Jr.  ';
        $rows[5]['suffix'] = '  ';
        $roles = User::query()->pluck('role', 'id')->all();

        $preview = $this->preview($rows);
        $this->submitRoster($preview['token'], $preview['approved'])->assertRedirectContains('/admin/associations/');

        $association = Association::query()->sole();
        foreach (AssociationPosition::cases() as $index => $position) {
            $this->assertDatabaseHas('memberships', [
                'association_id' => $association->id, 'first_name' => 'Member'.($index + 1),
                'position' => $position->value, 'association_role_id' => $position->id(),
            ]);
        }
        $this->assertDatabaseHas('memberships', ['first_name' => 'Member6', 'position' => 'member']);
        $this->assertSame('Jr.', $association->currentPresidentTerm->membership->suffix);
        $this->assertDatabaseHas('memberships', ['first_name' => 'Member6', 'suffix' => null]);
        $this->assertSame($roles, User::query()->pluck('role', 'id')->all());
        $this->assertSame('Member1', $association->currentPresidentTerm->membership->first_name);
        $this->assertDatabaseCount('officer_terms', 4);
        Log::shouldHaveReceived('info')->once()->with('Account access roster_imported', [
            'user_id' => $this->admin->id, 'actor_id' => $this->admin->id, 'association_id' => $association->id,
            'rows_created' => 15, 'rows_updated' => 0, 'rows_skipped' => 0,
            'position_assignments' => array_fill_keys(AssociationPosition::OFFICER_CODES, 1),
        ]);
    }

    public function test_roster_rejects_a_suffix_longer_than_the_membership_field(): void
    {
        $rows = $this->roster();
        $rows[0]['suffix'] = str_repeat('a', 31);
        $preview = $this->preview($rows);

        $this->assertFalse($preview['rows'][0]['valid']);
        $this->postJson('/admin/associations', [
            'draft' => $preview['token'], 'selection' => $this->selectionPayload($preview['approved'], [], null),
        ])->assertUnprocessable()->assertJsonValidationErrors('rows.2');
        $this->assertNothingEstablished();
    }

    public function test_missing_and_unparseable_birthdates_are_row_errors(): void
    {
        $rows = $this->roster();
        $rows[0]['birth_date'] = ' ';
        $rows[1]['birth_date'] = '2000-02-30';

        $preview = $this->preview($rows);
        $this->assertSame(['Enter the member?s birthdate in YYYY-MM-DD format.'], $preview['rows'][0]['demographic_errors']);
        $this->assertSame(['Enter a valid birthdate in YYYY-MM-DD format.'], $preview['rows'][1]['demographic_errors']);
        $this->assertNotContains(2, $preview['approved']);
        $this->assertNotContains(3, $preview['approved']);
        $this->submitRoster($preview['token'], range(2, 16))->assertUnprocessable();
        $this->assertNothingEstablished();
    }

    public function test_duplicate_and_unknown_positions_fail_by_row_and_the_remaining_roster_is_saved(): void
    {
        Log::spy();
        $rows = $this->roster(19);
        $rows[15]['position'] = 'President';
        $rows[16]['position'] = ' PRESIDENT ';
        $rows[17]['position'] = 'Chairperson';
        $rows[18]['position'] = 'Treasurer'.str_repeat(' ', 255).'and Chairperson';
        $preview = $this->preview($rows);

        $this->assertCount(15, $preview['approved']);
        $this->assertSame(['Row 17: President is repeated in this file.'], $preview['rows'][15]['errors']);
        $this->assertSame(['Row 18: President is repeated in this file.'], $preview['rows'][16]['errors']);
        $this->assertStringContainsString('Row 19: Unknown position', $preview['rows'][17]['errors'][0]);
        $this->assertStringContainsString('Row 20: Unknown position', $preview['rows'][18]['errors'][0]);
        $this->submitRoster($preview['token'], [...array_slice($preview['approved'], 0, 14), 17])->assertUnprocessable();
        $this->assertNothingEstablished();

        $this->submitRoster($preview['token'], [...$preview['approved'], 17, 18, 19, 20])
            ->assertRedirectContains('/admin/associations/');
        $this->assertDatabaseCount('memberships', 15);
        $this->assertDatabaseMissing('memberships', ['first_name' => 'Member16']);
        $this->assertDatabaseMissing('memberships', ['first_name' => 'Member17']);
        $this->assertDatabaseMissing('memberships', ['first_name' => 'Member18']);
        $this->assertDatabaseCount('officer_terms', 0);
        Log::shouldHaveReceived('info')->once()->with('Account access roster_imported', [
            'user_id' => $this->admin->id, 'actor_id' => $this->admin->id, 'association_id' => Association::query()->sole()->id,
            'rows_created' => 15, 'rows_updated' => 0, 'rows_skipped' => 4, 'position_assignments' => [],
        ]);
    }

    public function test_pending_import_rechecks_scope_and_skips_an_officer_conflict_found_at_commit(): void
    {
        $association = $this->pendingAssociation();
        $rows = $this->roster(16);
        $rows[0]['position'] = 'President';
        $rows[1]['position'] = 'Secretary';
        $preview = route('field-officer.associations.roster.preview', $association);
        $store = route('field-officer.associations.roster.store', $association);
        $token = $this->actingAs($this->officer)->post($preview, ['members_csv' => $this->csv($rows)])
            ->assertOk()->viewData('draftToken');
        $submission = ['draft' => $token, 'selection' => $this->selectionPayload(range(2, 17), [], null)];

        $unassigned = User::factory()->create(['staff_role' => 'field_officer']);
        $this->actingAs($unassigned)->post($store, $submission)->assertNotFound();
        $this->assertDatabaseCount('memberships', 0);

        UuidFixtures::insert(DB::table('memberships'), [
            'association_id' => $association->id, 'first_name' => 'Existing', 'last_name' => 'President',
            'position' => 'president', 'association_role_id' => AssociationPosition::President->id(),
            'association_role_set' => true, 'joined_on' => '2026-11-27',
        ]);

        $this->actingAs($this->officer)->post($store, $submission)->assertRedirect()
            ->assertSessionHas('status', 'Initial roster imported. Row 2: President already has a current or scheduled holder in this association.');
        $this->assertDatabaseMissing('memberships', ['first_name' => 'Member1']);
        $this->assertDatabaseCount('memberships', 16);
        $this->assertDatabaseHas('officer_terms', ['position' => 'secretary', 'appointed_by' => $this->officer->id]);
        $this->assertFalse($association->fresh()->initial_roster_pending);
    }

    public function test_write_failure_rolls_back_memberships_and_officer_terms_without_a_success_audit(): void
    {
        Log::spy();
        $association = $this->pendingAssociation();
        $rows = $this->roster();
        $rows[0]['position'] = 'Secretary';
        $token = $this->actingAs($this->officer)
            ->post(route('field-officer.associations.roster.preview', $association), ['members_csv' => $this->csv($rows)])
            ->assertOk()->viewData('draftToken');
        DB::listen(function (QueryExecuted $query): void {
            if (str_starts_with($query->sql, 'update "associations" set "initial_roster_pending"')) {
                throw new \RuntimeException('Synthetic import failure.');
            }
        });

        $this->postJson(route('field-officer.associations.roster.store', $association), [
            'draft' => $token, 'selection' => $this->selectionPayload(range(2, 16), [], null),
        ])->assertInternalServerError()->assertExactJson(['message' => 'Something went wrong. Please try again later.']);

        $this->assertDatabaseCount('memberships', 0);
        $this->assertDatabaseCount('officer_terms', 0);
        $this->assertTrue($association->fresh()->initial_roster_pending);
        Log::shouldNotHaveReceived('info');
    }

    private function pendingAssociation(): Association
    {
        $association = $this->existingAssociation(1);
        $association->initial_roster_pending = true;
        $association->save();

        return $association;
    }

    public function test_contact_csv_previews_and_saves_optional_fields_for_members_and_the_president(): void
    {
        $blankContact = ['contact_number' => '', 'contact_email' => '', 'residential_address' => ''];
        $rows = array_map(fn (array $row) => $row + $blankContact, $this->roster(16));
        $rows[0]['contact_number'] = '+63 917 555 0100';
        $rows[0]['contact_email'] = 'roster@example.test';
        $rows[0]['residential_address'] = '12 Sample Street, Davao City';
        $rows[1]['contact_number'] = '09175550101';
        $rows[15]['contact_number'] = '+1 202 555 0100';
        $rows[15]['contact_email'] = 'invalid-address';

        $preview = $this->preview($rows);
        $this->assertSame($rows[0]['contact_number'], $preview['rows'][0]['data']['contact_number']);
        $this->assertSame($rows[0]['contact_email'], $preview['rows'][0]['data']['contact_email']);
        $this->assertSame($rows[0]['residential_address'], $preview['rows'][0]['data']['residential_address']);
        $this->assertFalse($preview['rows'][15]['valid']);
        $this->assertCount(2, $preview['rows'][15]['errors']);
        $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 2)->assertUnprocessable();
        $this->assertNothingEstablished();

        unset($rows[15]);
        $previousTemplate = array_values(array_diff(array_keys(AssociationRosterService::COLUMNS), ['suffix']));
        $preview = $this->preview($rows, $previousTemplate);
        $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 2)->assertRedirectContains('/admin/associations/');

        $association = Association::query()->firstOrFail();
        $president = $association->currentPresidentTerm->membership;
        $this->assertSame($rows[0]['contact_number'], $president->contact_number);
        $this->assertSame($rows[0]['contact_email'], $president->contact_email);
        $this->assertSame($rows[0]['residential_address'], $president->residential_address);
        $this->assertNull($president->suffix);
        $this->assertDatabaseHas('memberships', ['first_name' => 'Member2', 'contact_number' => '09175550101']);
        $this->assertDatabaseCount('memberships', 15);
        $this->get('/admin')->assertOk()->assertDontSee($president->contact_email);
        $this->get(route('admin.associations.members.index', $association))->assertOk()->assertDontSee($president->contact_email);
        $this->get(route('admin.associations.members.edit', [$association, $president]))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee($president->contact_email)->assertSee($president->residential_address);
    }

    public function test_roster_approves_on_the_eighteenth_manila_birthday_and_accepts_blank_sex(): void
    {
        $rows = $this->roster();
        $rows[0]['birth_date'] = '2008-11-28';
        $rows[0]['sex'] = 'female';
        $preview = $this->preview($rows);
        $this->assertTrue($preview['rows'][0]['valid']);
        $this->assertTrue($preview['rows'][1]['valid']);

        $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 2)->assertRedirectContains('/admin/associations/');

        $association = Association::query()->firstOrFail();
        $president = $association->currentPresidentTerm->membership;
        $this->assertSame('2008-11-28', $president->birth_date->toDateString());
        $this->assertSame('female', $president->sex);
        $this->assertDatabaseHas('memberships', ['first_name' => 'Member2', 'sex' => null]);
        $this->get('/admin')->assertOk()->assertDontSee('2008-11-28');
        $this->get(route('admin.associations.members.index', $association))->assertOk()->assertDontSee('2008-11-28');
        $this->get(route('admin.associations.members.edit', [$association, $president]))->assertOk()->assertSee('2008-11-28');
    }

    public function test_roster_blocks_unqualified_birth_dates_and_invalid_sex_values(): void
    {
        $rows = $this->roster(20);
        $rows[15]['birth_date'] = '2008-11-29';
        $rows[16]['birth_date'] = '';
        $rows[17]['birth_date'] = '2000-02-30';
        $rows[18]['birth_date'] = '2026-11-29';
        $rows[19]['sex'] = 'unexpected';
        $preview = $this->preview($rows);

        $this->assertCount(15, $preview['approved']);
        foreach (array_slice($preview['rows'], 15) as $row) {
            $this->assertFalse($row['valid']);
            $this->assertCount(1, $row['demographic_errors']);
            $this->submitRoster($preview['token'], [...array_slice($preview['approved'], 0, 14), $row['row']])
                ->assertUnprocessable();
        }
        $this->assertNothingEstablished();
    }

    public function test_legacy_csv_without_demographics_reaches_preview_and_can_be_corrected(): void
    {
        $header = ['first_name', 'middle_name', 'last_name', 'rsbsa_number', 'fishr_number'];
        $preview = $this->preview($this->roster(), $header);
        $this->assertSame([], $preview['approved']);
        $this->assertNull($preview['rows'][0]['data']['birth_date']);
        $this->assertNotEmpty($preview['rows'][0]['demographic_errors']);

        $response = $this->post('/admin/associations/preview/correct', [
            'draft' => $preview['token'], 'correction_row' => 2, 'birth_date' => '2008-11-28', 'sex' => 'male',
            'selection' => $this->selectionPayload([], [], null),
        ])->assertOk()->assertViewIs('admin.associations.preview');
        $corrected = $response->viewData('rows')[0];
        $this->assertTrue($corrected['valid']);
        $this->assertSame('male', $corrected['data']['sex']);
        $this->assertSame(1, $response->viewData('validCount'));
        $this->post('/admin/associations', ['draft' => $preview['token']])
            ->assertRedirect('/admin/associations/create')->assertSessionHasErrors('draft');
        $this->assertNothingEstablished();
    }

    public function test_invalid_and_duplicate_identifiers_do_not_count_as_valid_members(): void
    {
        $rows = $this->roster();
        $rows[0]['first_name'] = '';
        $rows[1]['rsbsa_number'] = $rows[2]['rsbsa_number'];
        $rows[3]['fishr_number'] = '000F';
        $rows[4]['fishr_number'] = '000F';
        $preview = $this->preview($rows);
        $this->assertCount(10, $preview['approved']);
        $this->assertFalse($preview['rows'][0]['valid']);
        $this->assertStringContainsString('repeated', implode(' ', $preview['rows'][1]['errors']));
        $this->assertStringContainsString('repeated', implode(' ', $preview['rows'][3]['errors']));
        $this->assertNothingEstablished();
    }

    public function test_import_rejects_duplicate_canonical_identity_as_row_errors(): void
    {
        $rows = $this->roster();
        $rows[0]['first_name'] = "Jos\u{00E9}";
        $rows[1]['first_name'] = "JOSE\u{0301}";
        $rows[1]['last_name'] = $rows[0]['last_name'];
        $rows[1]['birth_date'] = $rows[0]['birth_date'];
        $preview = $this->preview($rows);
        $this->assertStringContainsString('duplicate a roster identity', implode(' ', $preview['rows'][0]['errors']));
        $this->assertStringContainsString('duplicate a roster identity', implode(' ', $preview['rows'][1]['errors']));
        $this->assertNothingEstablished();
    }

    public function test_matching_names_without_identifiers_need_review_and_are_not_merged(): void
    {
        $rows = $this->roster();
        foreach ($rows as &$row) {
            $row['rsbsa_number'] = '';
        }
        unset($row);
        $rows[1]['first_name'] = $rows[0]['first_name'];
        $rows[1]['last_name'] = $rows[0]['last_name'];
        $rows[1]['birth_date'] = '1989-01-01';
        $preview = $this->preview($rows);
        $this->assertTrue($preview['rows'][0]['requires_review']);
        $this->assertCount(15, $preview['approved']);

        $this->submitRoster($preview['token'], $preview['approved'])->assertStatus(422)->assertSee('Confirm distinct identity');
        $this->assertNothingEstablished();

        $this->submitRoster($preview['token'], $preview['approved'], [2, 3])->assertRedirectContains('/admin/associations/');
        $this->assertDatabaseCount('memberships', 15);
        $this->assertSame(15, Membership::query()->whereNull('rsbsa_number')->whereNull('fishr_number')->count());
        $this->assertSame(2, Membership::query()->where('first_name', 'Member1')->where('last_name', 'Surname1')->count());
        $this->get('/admin')->assertSee('No President recorded');
    }

    public function test_cross_association_identifier_match_cannot_be_confirmed(): void
    {
        $other = $this->existingAssociation(1);
        UuidFixtures::insert(DB::table('memberships'), [
            'association_id' => $other->id, 'first_name' => 'Existing', 'last_name' => 'Person',
            'rsbsa_number' => '0000000001', 'joined_on' => '2026-11-27',
        ]);
        $preview = $this->preview($this->roster());
        $this->assertFalse($preview['rows'][0]['requires_review']);
        $this->assertFalse($preview['rows'][0]['valid']);

        $this->submitRoster($preview['token'], [...$preview['approved'], 2], [2])
            ->assertStatus(422)->assertSee('This person already has an active association membership.');
        $this->assertSame(1, Membership::query()->where('rsbsa_number', '0000000001')->count());
        $this->assertDatabaseCount('associations', 1);
    }
}
