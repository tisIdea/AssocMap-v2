<?php

// Checks establish association behavior.

namespace Tests\Feature;

use App\Models\Association;
use App\Models\Membership;
use App\Models\OfficerTerm;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EstablishAssociationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $officer;
    private int $barangayId;

    protected function beforeRefreshingDatabase(): void
    {
        $expected = [
            'database.default' => 'sqlite',
            'database.connections.sqlite.driver' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
        ];
        foreach ($expected as $key => $value) {
            if (config($key) !== $value) {
                throw new \RuntimeException('Association workflow tests require SQLite :memory: and array sessions/cache.');
            }
        }
        if (! empty(config('database.connections.sqlite.url'))) {
            throw new \RuntimeException('Association workflow tests require no database URL.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 00:30:00', 'Asia/Manila'));
        $this->admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->officer = User::factory()->create([
            'staff_role' => 'field_officer', 'first_name' => 'Assigned', 'last_name' => 'Officer',
        ]);
        $region = DB::table('regions')->insertGetId(['name' => 'Test Region', 'psgc_code' => '0700000000']);
        $province = DB::table('provinces')->insertGetId([
            'region_id' => $region, 'name' => 'Test Province', 'psgc_code' => '0702200000',
        ]);
        $municipality = DB::table('municipalities')->insertGetId([
            'province_id' => $province, 'name' => 'Test Municipality', 'psgc_code' => '0702201000',
        ]);
        $this->barangayId = DB::table('barangays')->insertGetId([
            'municipality_id' => $municipality, 'name' => 'Test Barangay', 'psgc_code' => '0702201001',
        ]);
    }

    public function test_template_is_blank_and_only_admin_can_establish_associations(): void
    {
        $this->get('/admin/associations/create')->assertRedirect('/login');
        $this->actingAs($this->officer, 'web')->get('/admin/associations/create')->assertForbidden();
        $this->actingAs($this->admin, 'web')->get('/admin/associations/create')->assertOk();
        $this->get('/admin/associations/members-template')->assertOk()
            ->assertStreamedContent("first_name,middle_name,last_name,rsbsa_number,fishr_number\n");
    }

    public function test_registration_saves_officer_roster_and_selected_president_without_creating_accounts(): void
    {
        $rows = $this->roster();
        $rows[0]['fishr_number'] = '0000028';
        $preview = $this->preview($rows);
        $this->assertDatabaseCount('associations', 0);
        $this->assertDatabaseCount('memberships', 0);
        $draft = $preview['token'];

        $this->post('/admin/associations', [
            'draft' => $draft, 'approved_rows' => $preview['approved'], 'president_row' => 2,
        ])->assertRedirect('/admin');

        $association = Association::query()->firstOrFail();
        $this->assertSame('2026-11-28', $association->coverage_from->toDateString());
        $this->assertSame($this->officer->id, $association->currentFieldAssignment->field_officer_id);
        $this->assertSame('0000000001', $association->currentPresidentTerm->membership->rsbsa_number);
        $this->assertSame('0000028', $association->currentPresidentTerm->membership->fishr_number);
        $this->assertNull($association->currentPresidentTerm->membership->user_id);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('memberships', 15);
        $this->assertDatabaseCount('field_assignments', 1);
        $this->assertFalse(Schema::hasTable('projects'));
        $this->get('/admin')->assertOk()->assertSee('Pending')->assertSee('Assigned Officer')
            ->assertSee('Member1 Surname1')->assertSee('Test Municipality')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->post('/admin/associations', [
            'draft' => $draft, 'approved_rows' => $preview['approved'],
        ])->assertRedirect('/admin/associations/create')->assertSessionHasErrors('draft');
        $this->assertDatabaseCount('associations', 1);
    }

    public function test_fewer_than_fifteen_approved_members_saves_nothing(): void
    {
        $preview = $this->preview($this->roster(14));
        $this->post('/admin/associations', [
            'draft' => $preview['token'], 'approved_rows' => $preview['approved'],
        ])->assertStatus(422)->assertViewHas('errors', fn ($errors) => $errors->has('approved_rows'));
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

        $this->post('/admin/associations', [
            'draft' => $preview['token'], 'approved_rows' => $preview['approved'],
        ])->assertStatus(422)->assertSee('Confirm distinct identity');
        $this->assertNothingEstablished();

        $this->post('/admin/associations', [
            'draft' => $preview['token'], 'approved_rows' => $preview['approved'], 'reviewed_rows' => [2, 3],
        ])->assertRedirect('/admin');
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

        $this->post('/admin/associations', [
            'draft' => $preview['token'], 'approved_rows' => $preview['approved'],
        ])->assertStatus(422)->assertSee('Confirm distinct identity');
        $this->assertDatabaseCount('associations', 1);

        $this->post('/admin/associations', [
            'draft' => $preview['token'], 'approved_rows' => $preview['approved'], 'reviewed_rows' => [2],
        ])->assertRedirect('/admin');
        $this->assertSame(2, Membership::query()->where('rsbsa_number', '0000000001')->count());
        $this->assertDatabaseCount('associations', 2);
    }

    public function test_officer_filling_up_after_preview_saves_none_of_the_new_records(): void
    {
        $preview = $this->preview($this->roster());
        foreach (range(1, 4) as $slot) {
            $this->existingAssociation($slot);
        }
        $this->post('/admin/associations', [
            'draft' => $preview['token'], 'approved_rows' => $preview['approved'],
        ])->assertStatus(422)->assertSee('no slot available');
        $this->assertDatabaseCount('associations', 4);
        $this->assertDatabaseCount('field_assignments', 4);
        $this->assertDatabaseCount('memberships', 0);
        $this->assertDatabaseCount('officer_terms', 0);
        $this->get('/admin/associations/create')->assertOk()->assertDontSee('Assigned Officer');
    }

    public function test_tampered_preview_and_president_outside_approved_roster_save_nothing(): void
    {
        $preview = $this->preview($this->roster());
        $this->post('/admin/associations', [
            'draft' => $preview['token'], 'approved_rows' => $preview['approved'], 'president_row' => 999,
        ])->assertStatus(422)->assertSee('must be in the approved roster');
        $this->assertNothingEstablished();

        $this->post('/admin/associations', [
            'draft' => 'invalid-token', 'approved_rows' => $preview['approved'],
        ])->assertRedirect('/admin/associations/create')->assertSessionHasErrors('draft');
        $this->assertNothingEstablished();
    }

    public function test_president_handover_uses_membership_and_preserves_previous_term(): void
    {
        $preview = $this->preview($this->roster());
        $this->post('/admin/associations', [
            'draft' => $preview['token'], 'approved_rows' => $preview['approved'], 'president_row' => 2,
        ])->assertRedirect('/admin');
        $association = Association::query()->firstOrFail();
        $oldTerm = OfficerTerm::query()->firstOrFail();
        $nextMember = $association->memberships()->where('first_name', 'Member2')->firstOrFail();

        $this->travelTo(Carbon::parse('2026-11-29 00:30:00', 'Asia/Manila'));
        $this->patch('/admin/associations/'.$association->id.'/president', [
            'membership_id' => $nextMember->id,
        ])->assertRedirect('/admin');
        $this->assertDatabaseCount('officer_terms', 2);
        $this->assertSame('2026-11-29', $oldTerm->fresh()->ends_on->toDateString());
        $this->assertSame($nextMember->id, $association->fresh()->currentPresidentTerm->membership_id);
        $this->get('/admin')->assertSee('Member2 Surname2')->assertDontSee('Member1 Surname1');
        $this->assertDatabaseCount('field_assignments', 1);

        DB::table('memberships')->where('id', $nextMember->id)->update(['ended_on' => '2026-11-29']);
        $this->get('/admin')->assertSee('No President recorded');
    }

    public function test_president_cannot_be_selected_from_another_association(): void
    {
        $first = $this->existingAssociation(1);
        $second = $this->existingAssociation(2);
        $memberId = DB::table('memberships')->insertGetId([
            'association_id' => $second->id, 'first_name' => 'Other', 'last_name' => 'Member', 'joined_on' => '2026-11-27',
        ]);
        $this->actingAs($this->admin, 'web')->patch('/admin/associations/'.$first->id.'/president', [
            'membership_id' => $memberId,
        ])->assertNotFound();
        $this->assertDatabaseCount('officer_terms', 0);
    }

    public function test_manila_date_selects_new_officer_on_exclusive_handover_boundary(): void
    {
        $association = $this->existingAssociation(1);
        $next = User::factory()->create(['staff_role' => 'field_officer', 'first_name' => 'Next', 'last_name' => 'Officer']);
        DB::transaction(function () use ($association, $next) {
            DB::table('field_assignments')->where('association_id', $association->id)->update(['ends_on' => '2026-11-28']);
            DB::table('field_assignments')->insert([
                'association_id' => $association->id, 'field_officer_id' => $next->id, 'capacity_slot' => 1, 'starts_on' => '2026-11-28',
            ]);
        });
        $this->actingAs($this->admin, 'web')->get('/admin')->assertSee('Next Officer')->assertDontSee('Assigned Officer');
        $this->assertDatabaseCount('field_assignments', 2);
    }

    public function test_membership_identifiers_are_unique_within_the_association(): void
    {
        $association = $this->existingAssociation(1);
        $data = [
            'association_id' => $association->id, 'first_name' => 'First', 'last_name' => 'Member',
            'rsbsa_number' => '0000001', 'joined_on' => '2026-11-27',
        ];
        DB::table('memberships')->insert($data);
        $this->expectException(QueryException::class);
        DB::table('memberships')->insert(array_replace($data, ['first_name' => 'Second']));
    }

    private function preview(array $rows): array
    {
        $response = $this->actingAs($this->admin, 'web')->post('/admin/associations/preview', [
            'name' => 'New Association', 'barangay_id' => $this->barangayId, 'field_officer_id' => $this->officer->id,
            'members_csv' => $this->csv($rows),
        ])->assertOk()->assertViewIs('admin.associations.preview');
        $parsed = $response->viewData('rows');

        return [
            'token' => $response->viewData('draftToken'),
            'rows' => $parsed,
            'approved' => array_column(array_filter($parsed, fn (array $row) => $row['valid']), 'row'),
        ];
    }

    private function roster(int $count = 15): array
    {
        $rows = [];
        foreach (range(1, $count) as $number) {
            $rows[] = [
                'first_name' => 'Member'.$number, 'middle_name' => '', 'last_name' => 'Surname'.$number,
                'rsbsa_number' => str_pad((string) $number, 10, '0', STR_PAD_LEFT), 'fishr_number' => '',
            ];
        }

        return $rows;
    }

    private function csv(array $rows): UploadedFile
    {
        $stream = fopen('php://temp', 'w+');
        fputcsv($stream, ['first_name', 'middle_name', 'last_name', 'rsbsa_number', 'fishr_number'], ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_values($row), ',', '"', '');
        }
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return UploadedFile::fake()->createWithContent('members.csv', $content);
    }

    private function existingAssociation(int $slot): Association
    {
        return DB::transaction(function () use ($slot) {
            $id = DB::table('associations')->insertGetId([
                'name' => 'Existing Association '.$slot, 'barangay_id' => $this->barangayId,
                'coverage_from' => '2026-11-27', 'created_by' => $this->admin->id,
            ]);
            DB::table('field_assignments')->insert([
                'association_id' => $id, 'field_officer_id' => $this->officer->id,
                'capacity_slot' => $slot, 'starts_on' => '2026-11-27',
            ]);

            return Association::query()->findOrFail($id);
        });
    }

    private function assertNothingEstablished(): void
    {
        $this->assertDatabaseCount('associations', 0);
        $this->assertDatabaseCount('field_assignments', 0);
        $this->assertDatabaseCount('memberships', 0);
        $this->assertDatabaseCount('officer_terms', 0);
    }
}
