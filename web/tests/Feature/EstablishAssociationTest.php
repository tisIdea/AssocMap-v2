<?php

// Checks establish association behavior.

namespace Tests\Feature;

use App\Models\Association;
use App\Models\Membership;
use App\Models\OfficerTerm;
use App\Services\AssociationRosterService;
use Carbon\CarbonInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\Support\AssociationTestCase;

class EstablishAssociationTest extends AssociationTestCase
{
    public function test_template_is_blank_and_only_admin_can_establish_associations(): void
    {
        $this->get('/admin/associations/create')->assertRedirect('/login');
        $this->actingAs($this->officer, 'web')->get('/admin/associations/create')->assertForbidden();
        $this->actingAs($this->admin, 'web')->get('/admin/associations/create')->assertOk();
        $this->get('/admin/associations/members-template')->assertOk()
            ->assertStreamedContent("first_name,middle_name,last_name,rsbsa_number,fishr_number,contact_number,contact_email,residential_address,birth_date,sex\n");
    }

    public function test_registration_saves_officer_roster_and_selected_president_without_creating_accounts(): void
    {
        $rows = $this->roster();
        $rows[0]['fishr_number'] = '0000028';
        $preview = $this->preview($rows);
        $this->assertDatabaseCount('associations', 0);
        $this->assertDatabaseCount('memberships', 0);
        $draft = $preview['token'];

        $this->submitRoster($draft, $preview['approved'], presidentRow: 2)->assertRedirect('/admin');

        $association = Association::query()->firstOrFail();
        $coverageFrom = $association->getAttribute('coverage_from');
        $this->assertInstanceOf(CarbonInterface::class, $coverageFrom);
        $this->assertSame('2026-11-28', $coverageFrom->toDateString());
        $this->assertSame($this->officer->id, $association->currentFieldAssignment->field_officer_id);
        $this->assertSame('0000000001', $association->currentPresidentTerm->membership->rsbsa_number);
        $this->assertSame('0000028', $association->currentPresidentTerm->membership->fishr_number);
        $this->assertNull($association->currentPresidentTerm->membership->user_id);
        $this->assertNull($association->currentPresidentTerm->membership->contact_number);
        $this->assertNull($association->currentPresidentTerm->membership->contact_email);
        $this->assertNull($association->currentPresidentTerm->membership->residential_address);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('memberships', 15);
        $this->assertDatabaseCount('field_assignments', 1);
        $this->assertDatabaseCount('projects', 0);
        $this->get('/admin')->assertOk()->assertSee('View all associations')->assertSee('Assigned Officer')
            ->assertSee('Member1 Surname1')->assertSee('Test Municipality')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->submitRoster($draft, $preview['approved'])
            ->assertRedirect('/admin/associations/create')->assertSessionHasErrors('draft');
        $this->assertDatabaseCount('associations', 1);
        // Retrying the consumed draft must not create a second establishment event.
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'association.established')->where('subject_id', (string) $association->id)->count());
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

        $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 2)->assertRedirect('/admin');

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

        $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 2)->assertRedirect('/admin');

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

    public function test_approval_rechecks_birth_dates_from_an_earlier_draft(): void
    {
        $preview = $this->preview($this->roster());
        $payload = json_decode(Crypt::decryptString($preview['token']), true, 512, JSON_THROW_ON_ERROR);
        unset($payload['rows'][0]['data']['birth_date']);
        $draft = Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR));

        $this->submitRoster($draft, $preview['approved'])
            ->assertUnprocessable()->assertSee('Resolve invalid or duplicate rows before saving.');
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

    public function test_fewer_than_fifteen_approved_members_saves_nothing(): void
    {
        $preview = $this->preview($this->roster(14));
        $this->submitRoster($preview['token'], $preview['approved'])
            ->assertStatus(422)->assertViewHas('errors', fn ($errors) => $errors->has('approved_rows'));
        $this->assertNothingEstablished();
    }

    public function test_approval_rejects_incomplete_or_malformed_selection_payloads(): void
    {
        $preview = $this->preview($this->roster());
        $approvedRows = $preview['approved'];
        $payloads = [
            [],
            ['selection' => '{'],
            ['selection' => str_repeat('x', 12_001)],
            ['selection' => json_encode(['approved_rows' => $approvedRows, 'reviewed_rows' => []], JSON_THROW_ON_ERROR)],
            ['selection' => json_encode(['approved_rows' => $approvedRows, 'reviewed_rows' => [], 'president_row' => ''], JSON_THROW_ON_ERROR)],
            ['selection' => $this->selectionPayload([...$approvedRows, 2], [], null)],
            ['selection' => $this->selectionPayload($approvedRows, [(object) ['row' => 2]], null)],
            ['selection' => $this->selectionPayload($approvedRows, [], 1002)],
        ];

        foreach ($payloads as $payload) {
            $this->post('/admin/associations', ['draft' => $preview['token']] + $payload)->assertUnprocessable();
        }

        $this->submitRoster($preview['token'], $approvedRows, [2])
            ->assertUnprocessable()->assertSee('Confirm only valid rows flagged for review');
        $this->assertNothingEstablished();
    }

    public function test_one_selection_payload_keeps_all_approvals_reviews_and_the_last_president_choice(): void
    {
        $rows = array_map(fn (array $row) => array_replace($row, [
            'first_name' => 'Matching',
            'last_name' => 'Name',
        ]), $this->roster(1000));
        $preview = $this->preview($rows);
        $selected = $preview['approved'];
        $this->assertCount(1000, $selected);

        $this->submitRoster($preview['token'], $selected, $selected, 1001)->assertRedirect('/admin');

        $this->assertDatabaseCount('memberships', 1000);
        $this->assertSame('0000001000', OfficerTerm::query()->sole()->membership->rsbsa_number);
    }

    public function test_postgresql_coverage_constraints_accept_the_complete_registration(): void
    {
        $this->requirePostgres();
        $preview = $this->preview($this->roster());
        $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 2)->assertRedirect('/admin');

        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');

        $this->assertDatabaseCount('associations', 1);
        $this->assertDatabaseCount('field_assignments', 1);
        $this->assertDatabaseCount('memberships', 15);
        $this->assertDatabaseCount('officer_terms', 1);
    }

    public function test_postgresql_late_coverage_rejection_rolls_back_the_complete_registration(): void
    {
        $this->requirePostgres();
        $preview = $this->preview($this->roster());
        Log::spy();
        DB::listen(function (QueryExecuted $query): void {
            if (! str_starts_with($query->sql, 'insert into "officer_terms" ')) {
                return;
            }

            // The President term is the final write. Introduce a gap before the transaction can finish.
            $this->assertDatabaseCount('memberships', 15);
            $this->assertDatabaseCount('officer_terms', 1);
            DB::table('field_assignments')->where('association_id', Association::query()->sole()->id)
                ->update(['starts_on' => '2026-11-29']);
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        });

        $response = $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 2)->assertInternalServerError();
        $this->assertPrivateFailure($response, 'admin.associations.store');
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

        $this->submitRoster($preview['token'], $preview['approved'], [2, 3])->assertRedirect('/admin');
        $this->assertDatabaseCount('memberships', 15);
        $this->assertSame(15, Membership::query()->whereNull('rsbsa_number')->whereNull('fishr_number')->count());
        $this->assertSame(2, Membership::query()->where('first_name', 'Member1')->where('last_name', 'Surname1')->count());
        $this->get('/admin')->assertSee('No President recorded');
    }

    public function test_cross_association_identifier_match_requires_confirmation_but_is_allowed(): void
    {
        $other = $this->existingAssociation(1);
        DB::table('memberships')->insert([
            'association_id' => $other->id, 'first_name' => 'Existing', 'last_name' => 'Person',
            'rsbsa_number' => '0000000001', 'joined_on' => '2026-11-27',
        ]);
        $preview = $this->preview($this->roster());
        $this->assertTrue($preview['rows'][0]['requires_review']);

        $this->submitRoster($preview['token'], $preview['approved'])->assertStatus(422)->assertSee('Confirm distinct identity');
        $this->assertDatabaseCount('associations', 1);

        $this->submitRoster($preview['token'], $preview['approved'], [2])->assertRedirect('/admin');
        $this->assertSame(2, Membership::query()->where('rsbsa_number', '0000000001')->count());
        $this->assertDatabaseCount('associations', 2);
    }

    public function test_officer_filling_up_after_preview_saves_none_of_the_new_records(): void
    {
        $preview = $this->preview($this->roster());
        foreach (range(1, 4) as $slot) {
            $this->existingAssociation($slot);
        }
        $this->submitRoster($preview['token'], $preview['approved'])->assertStatus(422)->assertSee('no slot available');
        $this->assertDatabaseCount('associations', 4);
        $this->assertDatabaseCount('field_assignments', 4);
        $this->assertDatabaseCount('memberships', 0);
        $this->assertDatabaseCount('officer_terms', 0);
        $this->get('/admin/associations/create')->assertOk()->assertDontSee('Assigned Officer');
    }

    public function test_tampered_preview_and_president_outside_approved_roster_save_nothing(): void
    {
        $preview = $this->preview($this->roster());
        $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 999)
            ->assertStatus(422)->assertSee('must be in the approved roster');
        $this->assertNothingEstablished();

        $this->submitRoster('invalid-token', $preview['approved'])
            ->assertRedirect('/admin/associations/create')->assertSessionHasErrors('draft');
        $this->assertNothingEstablished();
    }

    public function test_president_handover_uses_membership_and_preserves_previous_term(): void
    {
        $preview = $this->preview($this->roster());
        $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 2)->assertRedirect('/admin');
        $association = Association::query()->firstOrFail();
        $oldTerm = OfficerTerm::query()->firstOrFail();
        $nextMember = $association->memberships()->where('first_name', 'Member2')->firstOrFail();

        $this->travelTo(Carbon::parse('2026-11-29 00:30:00', 'Asia/Manila'));
        $this->patch('/admin/associations/'.$association->id.'/president', [
            'membership_id' => $nextMember->id,
        ])->assertRedirect('/admin');
        $this->assertDatabaseCount('officer_terms', 2);
        $endsOn = $oldTerm->fresh()->getAttribute('ends_on');
        $this->assertInstanceOf(CarbonInterface::class, $endsOn);
        $this->assertSame('2026-11-29', $endsOn->toDateString());
        $this->assertSame($nextMember->id, $association->fresh()->currentPresidentTerm->membership_id);
        $this->get('/admin')->assertSee('Member2 Surname2')->assertDontSee('Member1 Surname1');
        $this->assertDatabaseCount('field_assignments', 1);

        DB::table('memberships')->where('id', $nextMember->id)->update(['ended_on' => '2026-11-29']);
        $this->get('/admin')->assertSee('No President recorded');
    }

    private function preview(array $rows, ?array $header = null): array
    {
        $response = $this->actingAs($this->admin, 'web')->post('/admin/associations/preview', [
            'name' => 'New Association', 'barangay_id' => $this->barangayId, 'field_officer_id' => $this->officer->id,
            'members_csv' => $this->csv($rows, $header),
        ])->assertOk()->assertViewIs('admin.associations.preview');
        $parsed = $response->viewData('rows');

        return [
            'token' => $response->viewData('draftToken'),
            'rows' => $parsed,
            'approved' => array_column(array_filter($parsed, fn (array $row) => $row['valid']), 'row'),
        ];
    }

    private function submitRoster(string $draft, array $approvedRows, array $reviewedRows = [], ?int $presidentRow = null): TestResponse
    {
        return $this->post('/admin/associations', [
            'draft' => $draft,
            'selection' => $this->selectionPayload($approvedRows, $reviewedRows, $presidentRow),
        ]);
    }

    private function selectionPayload(array $approvedRows, array $reviewedRows, ?int $presidentRow): string
    {
        return json_encode([
            'approved_rows' => $approvedRows,
            'reviewed_rows' => $reviewedRows,
            'president_row' => $presidentRow,
        ], JSON_THROW_ON_ERROR);
    }

    private function roster(int $count = 15): array
    {
        $rows = [];
        foreach (range(1, $count) as $number) {
            $rows[] = [
                'first_name' => 'Member'.$number, 'middle_name' => '', 'last_name' => 'Surname'.$number,
                'rsbsa_number' => str_pad((string) $number, 10, '0', STR_PAD_LEFT), 'fishr_number' => '',
                'birth_date' => '1990-01-01',
            ];
        }

        return $rows;
    }

    private function csv(array $rows, ?array $header = null): UploadedFile
    {
        $stream = fopen('php://temp', 'w+');
        $header ??= array_keys(AssociationRosterService::COLUMNS);
        fputcsv($stream, $header, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_map(fn (string $column) => $row[$column] ?? '', $header), ',', '"', '');
        }
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return UploadedFile::fake()->createWithContent('members.csv', $content);
    }

    private function assertNothingEstablished(): void
    {
        $this->assertDatabaseCount('associations', 0);
        $this->assertDatabaseCount('field_assignments', 0);
        $this->assertDatabaseCount('memberships', 0);
        $this->assertDatabaseCount('officer_terms', 0);
    }

    private function requirePostgres(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('This check needs PostgreSQL deferred coverage constraints.');
        }
    }
}
