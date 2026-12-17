<?php

namespace Tests\Feature;

use App\Models\Association;
use App\Models\Membership;
use Illuminate\Support\Facades\DB;
use Tests\Support\AssociationEstablishmentTestCase;
use Tests\Support\UuidFixtures;

class AssociationRosterImportTest extends AssociationEstablishmentTestCase
{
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

        $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 2)->assertRedirectContains('/admin/associations/');

        $association = Association::query()->firstOrFail();
        $president = $association->currentPresidentTerm->membership;
        $this->assertSame($rows[0]['contact_number'], $president->contact_number);
        $this->assertSame($rows[0]['contact_email'], $president->contact_email);
        $this->assertSame($rows[0]['residential_address'], $president->residential_address);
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

    public function test_matching_names_without_identifiers_need_review_and_are_not_merged(): void
    {
        $rows = $this->roster();
        foreach ($rows as &$row) {
            $row['rsbsa_number'] = '';
        }
        unset($row);
        $rows[1]['first_name'] = $rows[0]['first_name'];
        $rows[1]['last_name'] = $rows[0]['last_name'];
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

    public function test_cross_association_identifier_match_requires_confirmation_but_is_allowed(): void
    {
        $other = $this->existingAssociation(1);
        UuidFixtures::insert(DB::table('memberships'), [
            'association_id' => $other->id, 'first_name' => 'Existing', 'last_name' => 'Person',
            'rsbsa_number' => '0000000001', 'joined_on' => '2026-11-27',
        ]);
        $preview = $this->preview($this->roster());
        $this->assertTrue($preview['rows'][0]['requires_review']);

        $this->submitRoster($preview['token'], $preview['approved'])->assertStatus(422)->assertSee('Confirm distinct identity');
        $this->assertDatabaseCount('associations', 1);

        $this->submitRoster($preview['token'], $preview['approved'], [2])->assertRedirectContains('/admin/associations/');
        $this->assertSame(2, Membership::query()->where('rsbsa_number', '0000000001')->count());
        $this->assertDatabaseCount('associations', 2);
    }
}
