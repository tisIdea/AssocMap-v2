<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AuditRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AssociationTestCase;

// Verify history remains scoped to the signed-in account and authorized project.
class ScopedAuditHistoryTest extends AssociationTestCase
{
    public function test_personal_login_history_does_not_include_other_accounts_or_unidentified_attempts(): void
    {
        $other = User::factory()->create();
        foreach ([[$this->admin->id, '2026-11-01 02:00:00'], [$other->id, '2026-11-02 02:00:00']] as [$id, $time]) {
            DB::table('audit_logs')->insert(['id' => (string) Str::uuid7(), 'actor_id' => (string) $id, 'occurred_at' => $time, 'event' => 'auth.login', 'category' => 'accounts_access', 'outcome' => 'success']);
        }
        DB::table('audit_logs')->insert(['id' => (string) Str::uuid7(), 'event' => 'auth.login', 'category' => 'accounts_access', 'outcome' => 'failed']);
        $this->actingAs($this->admin)->get(route('account.login-history'))->assertOk()->assertSeeText('01 Nov 2026')->assertDontSeeText('02 Nov 2026')->assertDontSeeText('Failed');
        $this->actingAs($other)->get(route('account.login-history'))->assertOk()->assertSeeText('02 Nov 2026')->assertDontSeeText('01 Nov 2026')->assertDontSeeText('Failed');
    }

    public function test_admin_can_view_existing_project_history_and_other_roles_are_denied(): void
    {
        $association = $this->existingAssociation(1);
        $project = $association->projects()->forceCreate(['project_code' => 'HISTORY-TEST', 'project_name' => 'History project', 'created_by' => $this->admin->id]);
        $this->actingAs($this->admin);
        app(AuditRecorder::class)->record('project.registered', 'success', 'project', (string) $project->id);
        $url = route('admin.projects.history', $project->id);
        $this->get($url)->assertOk()->assertSeeText('project.registered');
        $this->get(route('admin.projects.history', 999999))->assertNotFound();
        $this->actingAs($this->officer)->get($url)->assertForbidden();
    }

    public function test_project_history_includes_only_related_records_of_that_project(): void
    {
        $association = $this->existingAssociation(1);
        $project = $association->projects()->forceCreate(['project_code' => 'HISTORY-ONE', 'project_name' => 'First', 'created_by' => $this->admin->id]);
        $other = $association->projects()->forceCreate(['project_code' => 'HISTORY-TWO', 'project_name' => 'Second', 'created_by' => $this->admin->id]);
        $first = DB::table('project_issues')->insertGetId(['project_id' => $project->id, 'reported_by' => $this->admin->id, 'title' => 'First', 'description' => 'Private']);
        $second = DB::table('project_issues')->insertGetId(['project_id' => $other->id, 'reported_by' => $this->admin->id, 'title' => 'Second', 'description' => 'Private']);
        $this->actingAs($this->admin);
        app(AuditRecorder::class)->record('operation.issue_logged', 'success', 'project_issue', (string) $first);
        app(AuditRecorder::class)->record('operation.issue_reported', 'success', 'project_issue', (string) $second);
        $this->get(route('admin.projects.history', $project->id))->assertOk()->assertSeeText('operation.issue_logged')->assertDontSeeText('operation.issue_reported')->assertDontSeeText('Private');
    }
}
