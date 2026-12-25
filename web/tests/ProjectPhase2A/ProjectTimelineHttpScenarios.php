<?php

namespace Tests\ProjectPhase2A;

use App\Models\Association;
use App\Models\Project;
use App\Models\ProjectHarvestKind;
use App\Models\User;
use App\Services\MembershipEligibility;
use App\Services\Project\Harvests;
use App\Services\Project\Issues;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait ProjectTimelineHttpScenarios
{
    public function test_timeline_scopes_and_groups_project_records(): void
    {
        [$project, , $treasurer, $harvest] = $this->financeHarvest('70.125');
        $training = $this->timelineTraining($project, 'Aquaculture management training');
        $filter = ['project' => $project->id];
        foreach (['admin' => $this->admin, 'field-officer' => $this->fo, 'member' => $treasurer] as $workspace => $actor) {
            $response = $this->actingAs($actor)->get(route($workspace.'.workspace.timeline', $filter))
                ->assertOk()->assertSeeInOrder(['Cycle started', 'Harvest recorded', 'Aquaculture management training', 'Fingerlings'])
                ->assertSee('70.125 kg')->assertSee(route($workspace.'.workspace.schedules', [
                    'type' => 'trainings', 'date' => $this->today, 'training' => $training,
                ]));
            $this->assertSame(2, substr_count($response->getContent(), '<time datetime='));
            $this->get(route($workspace.'.workspace.schedules', [
                'type' => 'trainings', 'date' => $this->today, 'training' => $training,
            ]))->assertOk()->assertSee('Aquaculture management training');
        }

        $member = route('member.workspace.timeline', $filter);
        $ordinary = User::factory()->create();
        DB::table('memberships')->insert([
            'id' => (string) Str::uuid7(), 'association_id' => $this->association->id, 'user_id' => $ordinary->id,
            'first_name' => 'Synthetic', 'last_name' => 'Member', 'joined_on' => $this->today,
        ]);
        $readers = [$ordinary, $this->secretary, $this->formerSecretary];
        foreach (['president', 'vice_president', 'treasurer'] as $position) {
            $actor = User::factory()->create();
            $expired = $position === 'treasurer';
            $this->assignOfficer($this->association, $actor, $expired ? $this->yesterday : $this->today,
                $expired ? $this->today : null, $position);
            $readers[] = $actor;
        }
        foreach ($readers as $reader) {
            $this->actingAs($reader)->get($member)->assertOk()->assertSee('Fingerlings')
                ->assertSee('Aquaculture management training')->assertDontSee('Harvest recorded')->assertDontSee('Cycle started');
            $this->get($member.'&type=harvest')->assertNotFound();
        }
        $this->actingAs($this->otherSecretary)->get($member)->assertNotFound();
        $this->get(route('member.workspace.timeline', ['association' => $project->association_id]))->assertNotFound();
        $this->actingAs($this->formerFo)->get(route('field-officer.workspace.timeline'))->assertOk()
            ->assertSee('No project activities')->assertDontSee($project->project_name);
        $this->get(route('field-officer.workspace.timeline', $filter))->assertNotFound();

        $harvest->forceFill(['voided_at' => now(), 'voided_by' => $this->admin->id, 'void_reason' => 'Synthetic historical void'])->save();
        $this->actingAs($treasurer)->get($member)->assertOk()->assertDontSee('Harvest recorded');
    }

    public function test_timeline_keeps_zero_and_denies_ambiguous_memberships(): void
    {
        [$project, $cycle, $treasurer] = $this->financeHarvest('5.125');
        $loss = app(Issues::class)->report($treasurer, $project, 'production_loss', 'Remaining stock', $this->today, 'Storm', ['cycle_id' => $cycle]);
        app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Final, $this->today, 0, loss: $loss);
        $url = route('member.workspace.timeline');
        $this->actingAs($treasurer)->get($url)->assertOk()->assertSee('0.000 kg')->assertSee('5.125 kg');
        $other = DB::table('memberships')->where('user_id', $this->otherSecretary->id)->value('association_id');
        if (Schema::hasColumn('membership_applications', 'distinct_identity_review')) {
            try {
                DB::transaction(fn () => $this->assignOfficer(Association::findOrFail($other), $treasurer, $this->today, null, 'president'));
                $this->fail('An installed exclusion should reject the second membership.');
            } catch (QueryException $exception) {
                $this->assertTrue(MembershipEligibility::isDatabaseOverlap($exception));
            }
            $this->get($url)->assertOk()->assertSee('0.000 kg');
            $this->get($url.'?association='.$other)->assertNotFound();

            return;
        }
        $this->assignOfficer(Association::findOrFail($other), $treasurer, $this->today, null, 'president');
        $this->get($url)->assertOk()->assertDontSee($project->id)->assertDontSee('Harvest recorded')
            ->assertViewHas('associations', fn ($options) => $options->isEmpty());
        $this->get($url.'?association='.$other)->assertNotFound();
        $this->get($url.'?association='.$project->association_id)->assertNotFound();
    }

    public function test_timeline_validates_and_filters_before_pagination(): void
    {
        $project = $this->approve();
        $url = route('field-officer.workspace.timeline');
        $this->actingAs($this->fo);
        foreach (['association' => 'invalid', 'project' => 'bad', 'type' => 'finance', 'from' => '2026-02-30',
            'to' => 'tomorrow', 'q' => str_repeat('x', 101), 'page' => 0] as $key => $invalid) {
            $this->getJson($url.'?'.http_build_query([$key => $invalid]))->assertUnprocessable();
        }
        $this->getJson($url.'?from='.$this->today.'&to='.$this->yesterday)->assertUnprocessable();
        $other = DB::table('field_assignments')->where('field_officer_id', $this->fo->id)
            ->where('association_id', '<>', $this->association->id)->value('association_id');
        $this->get($url.'?association='.$other.'&project='.$project->id)->assertNotFound();
        $this->get($url.'?association='.$other)->assertOk()->assertDontSee($project->id);
        for ($i = 0; $i < 26; $i++) {
            $this->timelineTraining($project, 'Water quality '.$i);
        }
        $this->timelineTraining($project, 'Other session');
        $filters = ['q' => 'WATER', 'association' => $this->association->id, 'project' => $project->id,
            'type' => 'trainings', 'from' => $this->today, 'to' => $this->today];
        $first = $this->get($url.'?'.http_build_query($filters))->assertOk()->assertDontSee('Other session')->viewData('rows');
        $this->assertSame(26, $first->total());
        $this->assertCount(25, $first);
        $this->get($first->nextPageUrl())->assertOk()->assertViewHas('filters', $filters)
            ->assertViewHas('rows', fn ($rows) => $rows->count() === 1);
        $this->get($url.'?q=missing')->assertOk()->assertSee('No activities match');
        $this->get($url.'?to='.$this->yesterday)->assertOk()->assertSee('No activities match');
        $this->get($url.'?type=deliveries')->assertOk()->assertSee('No activities match');
        $this->get($url.'?q=cage')->assertOk()->assertSee('Other session');
    }

    private function timelineTraining(Project $project, string $title): string
    {
        $id = (string) Str::uuid7();
        DB::table('project_trainings')->insert([
            'id' => $id, 'project_id' => $project->id, 'association_id' => $project->association_id,
            'recorded_by' => $this->fo->id, 'title' => $title, 'held_on' => $this->today,
        ]);

        return $id;
    }
}
