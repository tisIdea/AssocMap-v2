<?php

namespace Tests\ProjectPhase2A;

use App\Models\AccountRole;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectStatus;
use App\Models\ProjectVisit;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait ProjectVisitHttpScenarios
{
    public function test_phase_5e1_visit_audiences_keep_legacy_notes_staff_only(): void
    {
        $project = $this->approve();
        $post = route('field-officer.projects.visits.store', $project);
        $fo = route('field-officer.projects.show', ['project' => $project, 'tab' => 'visits']);
        $member = route('member.projects.show', ['project' => $project, 'tab' => 'visits']);
        $admin = route('admin.projects.show', ['project' => $project, 'tab' => 'visits']);

        $this->get($member)->assertRedirect(route('account.login'));
        $this->postJson($post, $this->visitPayload())->assertUnauthorized();
        $this->actingAs($this->formerFo)->get($fo)->assertNotFound();
        $this->postJson($post, $this->visitPayload())->assertNotFound();
        $this->actingAs($this->fo)->get($fo)->assertOk()
            ->assertSee('name="visit_date" type="date" required min="'.$this->today.'" max="'.$this->today.'"', false)
            ->assertSeeText('start of your current assignment')
            ->assertSee('No visit reports have been recorded for this project.')->assertSee('No follow-up scheduled');
        $this->get(route('field-officer.workspace.visits'))->assertOk()->assertSee($fo);

        $legacy = $this->postJson($post, ['observations' => 'Legacy confidential synthetic notes'] + $this->visitPayload())
            ->assertCreated()->json('id');
        $shared = $this->postJson($post, [
            'observations' => "<script>Literal note</script>\nSecond line",
            'follow_up_date' => $this->future(),
            'operation_key' => (string) Str::uuid(),
        ] + $this->visitPayload())->assertCreated()
            ->assertJsonPath('project_id', $project->id)
            ->assertJsonPath('field_officer_id', $this->fo->id)
            ->assertJsonMissingPath('operation_key')->json('id');

        $this->actingAs($this->admin)->get($admin.'&visit='.$legacy)->assertOk()
            ->assertSee('Legacy confidential synthetic notes')->assertSee('Submitted (Manila)')
            ->assertDontSee('data-visit-open="record"', false)->assertDontSee('request_fingerprint');
        $this->postJson($post, $this->visitPayload())->assertForbidden();

        $ordinary = User::factory()->create();
        DB::table('memberships')->insert([
            'id' => (string) Str::uuid7(), 'association_id' => $project->association_id, 'user_id' => $ordinary->id,
            'first_name' => 'Synthetic', 'last_name' => 'Member', 'joined_on' => $this->yesterday,
        ]);
        foreach ([$this->secretary, $ordinary] as $viewer) {
            $this->actingAs($viewer)->get($member.'&visit='.$shared)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertSee('<script>Literal note</script>')->assertDontSee('<script>Literal note</script>', false)
                ->assertSee('Second line')->assertDontSee('Submitted (Manila)')
                ->assertDontSee('Legacy confidential synthetic notes')->assertDontSee('data-visit-open="record"', false)
                ->assertViewHas('records', fn ($records) => (int) $records['summary']->total === 1);
            $this->get($member.'&visit='.$legacy)->assertNotFound();
            $this->postJson($post, $this->visitPayload())->assertForbidden();
            self::assertFalse($viewer->can('view', ProjectVisit::findOrFail($legacy)));
            self::assertTrue($viewer->can('view', ProjectVisit::findOrFail($shared)));
        }
        $this->get(route('admin.projects.show', ['project' => $project, 'audit' => 1]))->assertForbidden();
        $this->get($member.'&visit=invalid')->assertNotFound();
        DB::table('memberships')->where('user_id', $ordinary->id)->update(['ended_on' => $this->today]);
        $this->get($member)->assertNotFound();
        $this->actingAs($this->otherSecretary)->get($member.'&visit='.$shared)->assertNotFound();

        $replacement = User::factory()->create(['role' => AccountRole::FieldOfficer]);
        DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on')
            ->update(['field_officer_id' => $replacement->id]);
        $this->actingAs($replacement)->get($fo.'&visit='.$legacy)->assertOk()
            ->assertSee(trim($this->fo->first_name.' '.$this->fo->last_name));
        $this->postJson($post, ['visit_date' => $this->yesterday] + $this->visitPayload())->assertNotFound();
        $this->actingAs($this->fo)->get($fo)->assertNotFound();
        $this->postJson($post, $this->visitPayload())->assertNotFound();
        self::assertSame($this->fo->id, ProjectVisit::findOrFail($shared)->field_officer_id);
    }

    public function test_phase_5e1_visit_writes_validate_and_replay_without_changing_project_state(): void
    {
        [$project] = $this->production();
        $post = route('field-officer.projects.visits.store', $project);
        $show = route('field-officer.projects.show', ['project' => $project, 'tab' => 'visits']);
        $this->actingAs($this->fo);
        foreach ([
            ['visit_date', $this->future()],
            ['follow_up_date', $this->yesterday],
            ['observations', " \t\n "],
            ['recommendations', " \t "],
            ['observations', str_repeat('a', 4001)],
            ['recommendations', str_repeat('b', 4001)],
            ['operation_key', 'invalid'],
        ] as [$field, $value]) {
            $this->postJson($post, [$field => $value] + $this->visitPayload())->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->postJson($post, ['visit_date' => $this->yesterday] + $this->visitPayload())->assertNotFound();
        $project->forceFill(['workflow_status' => ProjectStatus::Suspended])->save();
        $before = $this->visitIndependentState($project);
        $payload = ['operation_key' => (string) Str::uuid(), 'follow_up_date' => $this->future()] + $this->visitPayload();
        $id = $this->postJson($post, $payload + ['field_officer_id' => $this->admin->id])->assertCreated()
            ->assertJsonPath('project_id', $project->id)->assertJsonPath('field_officer_id', $this->fo->id)->json('id');
        $this->postJson($post, $payload)->assertCreated()->assertJsonPath('id', $id);
        $this->postJson($post, ['observations' => 'Changed request'] + $payload)->assertUnprocessable();
        self::assertSame(1, $project->visits()->count());
        $audit = ProjectAuditLog::where('record_id', $id)->where('action', ProjectVisit::SHARING_ACTION)->sole();
        self::assertSame(['operation_key', 'request_fingerprint'], array_keys($audit->new_values));
        self::assertSame($before, $this->visitIndependentState($project));

        $project->forceFill(['workflow_status' => ProjectStatus::Completed])->save();
        $this->get($show.'&visit='.$id)->assertOk()->assertSee('Visit history is read-only')
            ->assertDontSee('data-visit-open="record"', false);
        $this->postJson($post, ['operation_key' => (string) Str::uuid()] + $payload)->assertUnprocessable();
        $this->postJson($post, $payload)->assertCreated()->assertJsonPath('id', $id);
        $this->deleteJson($post.'/'.$id)->assertNotFound();
        $this->patchJson($post.'/'.$id, $payload)->assertNotFound();
        $project->forceFill(['archived_at' => now()])->save();
        $this->get($show)->assertNotFound();
        $this->postJson($post, $payload)->assertNotFound();
    }

    public function test_phase_5e1_visit_totals_and_follow_up_ignore_date_filters_and_pagination(): void
    {
        $project = $this->approve();
        $post = route('field-officer.projects.visits.store', $project);
        $url = route('field-officer.projects.show', ['project' => $project, 'tab' => 'visits']);
        $this->actingAs($this->fo);
        $dates = [$this->today, $this->future(), now('Asia/Manila')->addDays(3)->toDateString()];
        for ($index = 0; $index < 16; $index++) {
            $this->postJson($post, [
                'operation_key' => (string) Str::uuid(),
                'follow_up_date' => $dates[$index % count($dates)],
                'observations' => 'Synthetic paginated visit '.$index,
            ] + $this->visitPayload())->assertCreated();
        }
        $this->get($url.'&page=2')->assertOk()->assertViewHas('records', fn ($records) => $records['rows']->count() === 1
            && $records['rows']->total() === 16 && (int) $records['summary']->total === 16
            && $records['summary']->next_follow_up === $this->today && $records['summary']->latest === $this->today);
        $this->get($url.'&visit_to='.$this->yesterday)->assertOk()->assertViewHas('records', fn ($records) => $records['rows']->isEmpty()
            && (int) $records['summary']->total === 16 && $records['summary']->next_follow_up === $this->today);
        $this->getJson($url.'&visit_from='.$this->today.'&visit_to='.$this->yesterday)->assertUnprocessable();
        Auth::forgetGuards();
        $this->get($url)->assertRedirect();
    }

    private function visitPayload(): array
    {
        return [
            'visit_date' => $this->today,
            'observations' => 'Synthetic observation.',
            'recommendations' => 'Synthetic recommendation.',
        ];
    }

    private function visitIndependentState(Project $project): array
    {
        return [
            $project->fresh()->getRawOriginal(),
            $project->cycles()->orderBy('id')->get()->toArray(),
            $project->harvests()->orderBy('id')->get()->toArray(),
            $project->expenses()->orderBy('id')->get()->toArray(),
            $project->issues()->orderBy('id')->get()->toArray(),
            $project->units()->orderBy('id')->get()->toArray(),
            DB::table('project_site_damage')->where('project_id', $project->id)->orderBy('id')->get()->toJson(),
        ];
    }
}
