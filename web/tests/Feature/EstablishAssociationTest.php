<?php

// Checks establish association behavior.

namespace Tests\Feature;

use App\Models\Association;
use App\Models\OfficerTerm;
use App\Services\AssociationOfficerService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\AssociationEstablishmentTestCase;

class EstablishAssociationTest extends AssociationEstablishmentTestCase
{
    public function test_template_is_blank_and_only_admin_can_establish_associations(): void
    {
        $this->get('/admin/associations/create')->assertRedirect('/login');
        $this->actingAs($this->officer, 'web')->get('/admin/associations/create')->assertForbidden();
        $this->actingAs($this->admin, 'web')->get('/admin/associations/create')->assertOk();
        $this->get('/admin/associations/members-template')->assertOk()
            ->assertStreamedContent("first_name,middle_name,last_name,suffix,rsbsa_number,fishr_number,contact_number,contact_email,residential_address,birth_date,sex,position\n");
    }

    public function test_template_position_column_matches_import_validation(): void
    {
        $this->actingAs($this->admin, 'web');
        $template = $this->get(route('admin.associations.template'))->assertOk()->streamedContent();
        $headings = str_getcsv(trim($template), ',', '"', '');
        $this->assertContains('birth_date', $headings);
        $this->assertSame(1, count(array_keys($headings, 'position', true)));

        $rows = $this->roster();
        $rows[0]['position'] = 'Vice President';
        $rows[1]['position'] = 'Chairperson';
        $preview = $this->preview($rows);
        $this->assertTrue($preview['rows'][0]['valid']);
        $this->assertFalse($preview['rows'][1]['valid']);
        $this->assertStringContainsString('Unknown position', implode(' ', $preview['rows'][1]['errors']));
    }

    public function test_registration_saves_officer_roster_and_selected_president_without_creating_accounts(): void
    {
        $rows = $this->roster();
        $rows[0]['fishr_number'] = '0000028';
        $preview = $this->preview($rows);
        $this->assertDatabaseCount('associations', 0);
        $this->assertDatabaseCount('memberships', 0);
        $draft = $preview['token'];

        $saved = $this->submitRoster($draft, $preview['approved'], presidentRow: 2);

        $association = Association::query()->firstOrFail();
        $saved->assertRedirect(route('admin.associations.show', $association));
        $this->assertFalse($association->initial_roster_pending);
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
    }

    public function test_admin_can_establish_the_first_association_using_a_new_barangay(): void
    {
        $municipality = DB::table('municipalities')->insertGetId([
            'province_id' => DB::table('provinces')->value('id'), 'name' => 'Unserved Municipality', 'psgc_code' => '0702202000',
        ]);
        $detail = route('admin.areas.show', $municipality);
        $this->actingAs($this->admin, 'web')->get($detail)->assertOk()->assertSee('>No association</span>', false);
        $this->post('/admin/areas/barangays', [
            'municipality_id' => $municipality, 'name' => 'First Barangay', 'psgc_code' => '0702202001',
        ])->assertRedirect($detail);
        $this->barangayId = DB::table('barangays')->where('municipality_id', $municipality)->value('id');
        $this->get('/admin/associations/create')->assertOk()->assertSee('First Barangay');

        $preview = $this->preview($this->roster());
        $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 2)->assertRedirectContains('/admin/associations/');
        $this->assertDatabaseHas('associations', ['barangay_id' => $this->barangayId]);
        $this->get($detail)->assertOk()->assertSee('>Inactive</span>', false)
            ->assertViewHas('municipality', fn ($record) => $record->associations_count === 1);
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

    public function test_president_handover_uses_membership_and_preserves_previous_term(): void
    {
        $preview = $this->preview($this->roster());
        $this->submitRoster($preview['token'], $preview['approved'], presidentRow: 2)->assertRedirectContains('/admin/associations/');
        $association = Association::query()->whereHas('memberships', fn ($query) => $query->where('first_name', 'Member2'))->sole();
        $oldTerm = OfficerTerm::query()->where('association_id', $association->id)->sole();
        $nextMember = $association->memberships()->where('first_name', 'Member2')->firstOrFail();

        $this->travelTo(Carbon::parse('2026-11-29 00:30:00', 'Asia/Manila'));
        $this->patch('/admin/associations/'.$association->id.'/president', [
            'roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association),
            'membership_id' => $nextMember->id,
        ])->assertRedirect('/admin');
        self::assertSame(2, OfficerTerm::query()->where('association_id', $association->id)->count());
        $endsOn = $oldTerm->fresh()->getAttribute('ends_on');
        $this->assertInstanceOf(CarbonInterface::class, $endsOn);
        $this->assertSame('2026-11-29', $endsOn->toDateString());
        $this->assertSame($nextMember->id, $association->fresh()->currentPresidentTerm->membership_id);
        $this->get('/admin')->assertSee('Member2 Surname2')->assertDontSee('Member1 Surname1');
        self::assertSame(1, DB::table('field_assignments')->where('association_id', $association->id)->count());

        DB::table('memberships')->where('id', $nextMember->id)->update(['ended_on' => '2026-11-29']);
        $this->get('/admin')->assertSee('No President recorded');
    }
}
