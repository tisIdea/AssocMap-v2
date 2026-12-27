<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\AssociationOfficerService;
use App\Support\UuidRecord;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\AssociationTestCase;
use Tests\Support\UuidFixtures;

class AssociationRecordsTest extends AssociationTestCase
{
    public function test_only_admin_can_save_a_valid_public_association_description(): void
    {
        $association = $this->existingAssociation(1);
        $url = '/admin/associations/'.$association->id.'/description';

        $this->patch($url, ['description' => 'Community aquaculture'])->assertRedirect('/login');
        $this->actingAs($this->officer, 'web')->patch($url, ['description' => 'Community aquaculture'])->assertForbidden();
        $this->actingAs($this->admin, 'web')->from('/admin/associations/'.$association->id)
            ->patch($url, ['description' => str_repeat('a', 2001)])->assertSessionHasErrors('description');
        $this->patch($url, ['description' => 'Community aquaculture'])->assertRedirect('/admin/associations/'.$association->id);
        $this->assertDatabaseHas('associations', ['id' => $association->id, 'description' => 'Community aquaculture']);
        $this->get('/admin/associations/'.$association->id)->assertSee('Community aquaculture');
    }

    public function test_project_belongs_to_the_association(): void
    {
        $association = $this->existingAssociation(1);

        $project = new Project;
        $project->association()->associate($association);
        $project->project_code = 'SAAD-AQUA-001';
        $project->project_name = 'Community milkfish cage';
        $project->created_by = $this->admin->id;
        $project->save();
        $project->refresh();

        $this->assertTrue($project->association->is($association));
        $this->assertTrue($association->projects()->sole()->is($project));
        $this->assertSame('Test Municipality', $project->association->barangay->municipality->name);
        $this->assertNull($project->project_description);
        $this->assertSame($this->admin->id, $project->created_by);
        $this->assertNotNull($project->created_at);
        $this->assertNotNull($project->updated_at);
    }

    public function test_only_an_admin_can_update_contact_values_within_the_member_association(): void
    {
        $association = $this->existingAssociation(1);
        $otherAssociation = $this->existingAssociation(2);
        $memberId = UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $association->id, 'user_id' => $this->officer->id,
            'first_name' => 'Roster', 'last_name' => 'Member', 'joined_on' => '2026-11-27',
        ]);
        $url = route('admin.associations.members.edit', [$association, $memberId]);
        $wrongUrl = route('admin.associations.members.edit', [$otherAssociation, $memberId]);

        $this->get($url)->assertRedirect('/login');
        $this->actingAs($this->officer, 'web')->patch($url, ['contact_email' => 'contact@example.test'])->assertForbidden();
        $this->actingAs($this->admin, 'web')->get($wrongUrl)->assertNotFound();
        $this->patch($wrongUrl, ['contact_email' => 'contact@example.test'])->assertNotFound();
        $this->from($url)->patch($url, ['contact_number' => '123', 'contact_email' => 'invalid'])
            ->assertRedirect($url)->assertSessionHasErrors(['contact_number', 'contact_email']);

        $this->patch($url, [
            'contact_number' => '032 555 0100', 'contact_email' => 'contact@example.test',
            'residential_address' => 'Davao City', 'first_name' => 'Tampered',
        ])->assertRedirect($url);
        $this->assertDatabaseHas('memberships', [
            'id' => $memberId, 'first_name' => 'Roster', 'contact_number' => '032 555 0100',
            'contact_email' => 'contact@example.test', 'residential_address' => 'Davao City',
        ]);
        $this->assertSame($this->officer->email, $this->officer->fresh()->email);

        $this->patch($url, ['contact_number' => '', 'contact_email' => '', 'residential_address' => ''])->assertRedirect($url);
        $this->assertDatabaseHas('memberships', [
            'id' => $memberId, 'contact_number' => null, 'contact_email' => null, 'residential_address' => null,
        ]);
    }

    public function test_member_edit_validates_demographics_and_allows_blank_sex(): void
    {
        $association = $this->existingAssociation(1);
        $memberId = UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $association->id, 'first_name' => 'Existing', 'last_name' => 'Member',
            'joined_on' => '2026-11-27', 'contact_email' => 'contact@example.test',
        ]);
        $url = route('admin.associations.members.edit', [$association, $memberId]);

        $this->actingAs($this->admin, 'web')->from($url)->patch($url, [
            'birth_date' => '2000-02-30', 'sex' => 'unexpected',
        ])->assertRedirect($url)->assertSessionHasErrors(['birth_date', 'sex']);
        $this->patch($url, ['birth_date' => '1995-01-01', 'sex' => ''])->assertRedirect($url);
        $this->assertDatabaseHas('memberships', [
            'id' => $memberId, 'birth_date' => '1995-01-01', 'sex' => null, 'contact_email' => 'contact@example.test',
        ]);
    }

    public function test_database_rejects_invalid_membership_sex(): void
    {
        $association = $this->existingAssociation(1);
        $this->expectException(QueryException::class);
        UuidFixtures::insert(DB::table('memberships'), [
            'association_id' => $association->id, 'first_name' => 'Existing', 'last_name' => 'Member',
            'joined_on' => '2026-11-27', 'sex' => 'unexpected',
        ]);
    }

    public function test_member_write_error_omits_sql_and_personal_values(): void
    {
        $association = $this->existingAssociation(1);
        $member = $association->memberships()->forceCreate([
            'first_name' => 'Existing', 'last_name' => 'Member', 'joined_on' => '2026-11-27',
        ]);
        $email = 'sensitive-value@example.test';
        Log::spy();
        DB::listen(function (QueryExecuted $query) use ($email): void {
            if (! str_starts_with($query->sql, 'update "memberships" ')) {
                return;
            }

            $previous = new \PDOException("Private database detail: {$email}");
            $previous->errorInfo = ['23514'];
            throw new QueryException($query->connectionName, $query->sql, $query->bindings, $previous);
        });

        $response = $this->actingAs($this->admin, 'web')
            ->patch(route('admin.associations.members.update', [$association, $member]), ['contact_email' => $email])
            ->assertInternalServerError()->assertDontSee($email)->assertDontSee('update "memberships"');
        $this->assertPrivateFailure($response, 'admin.associations.members.update');
        $this->assertNull($member->fresh()->contact_email);
    }

    public function test_president_cannot_be_selected_from_another_association(): void
    {
        $first = $this->existingAssociation(1);
        $second = $this->existingAssociation(2);
        $memberId = UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $second->id, 'first_name' => 'Other', 'last_name' => 'Member', 'joined_on' => '2026-11-27',
        ]);
        $this->actingAs($this->admin, 'web')->patch('/admin/associations/'.$first->id.'/president', [
            'roster_revision' => app(AssociationOfficerService::class)->rosterRevision($first),
            'membership_id' => $memberId,
        ])->assertNotFound();
        $this->assertDatabaseMissing('officer_terms', ['association_id' => $first->id]);
        $this->assertDatabaseMissing('officer_terms', ['membership_id' => $memberId]);
    }

    public function test_membership_identifiers_are_unique_within_the_association(): void
    {
        $association = $this->existingAssociation(1);
        $data = [
            'association_id' => $association->id, 'first_name' => 'First', 'last_name' => 'Member',
            'rsbsa_number' => '0000001', 'joined_on' => '2026-11-27',
        ];
        UuidFixtures::insert(DB::table('memberships'), $data);
        $this->expectException(QueryException::class);
        UuidFixtures::insert(DB::table('memberships'), array_replace($data, ['first_name' => 'Second']));
    }
}
