<?php

namespace Tests\ProjectPhase2A;

use App\Models\ProjectAuditLog;
use App\Models\ProjectFinanceChange;
use App\Models\ProjectFundingSource;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectHarvestSale;
use App\Services\AssociationRegistrationService;
use App\Services\AssociationRosterService;
use App\Services\AuditRecorder;
use App\Services\Project\ApprovalImport;
use App\Services\Project\Harvests;
use App\Services\Project\Stocking;
use App\Services\Reporting\Analytics;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait AuditReportingScenarios
{
    public function test_phase7g_registration_records_initial_assignment_and_office_without_roster_contents(): void
    {
        $header = array_keys(AssociationRosterService::COLUMNS);
        $stream = tmpfile();
        fputcsv($stream, $header, ',', '"', '');
        foreach (range(1, 15) as $i) {
            $row = ['first_name' => 'Synthetic'.$i, 'last_name' => 'Member'.$i, 'birth_date' => '1990-01-01',
                'rsbsa_number' => (string) (7923456000 + $i)];
            fputcsv($stream, array_map(fn ($column) => $row[$column] ?? '', $header), ',', '"', '');
        }
        rewind($stream);
        $file = UploadedFile::fake()->createWithContent('members.csv', stream_get_contents($stream));
        fclose($stream);
        $rows = app(AssociationRosterService::class)->parse($file->getPathname());
        // Association and first assignment are created together under deferred coverage checks.
        DB::statement('SET CONSTRAINTS ALL DEFERRED');
        $association = app(AssociationRegistrationService::class)->register($this->admin, [
            'name' => 'Synthetic registration '.Str::ulid(), 'field_officer_id' => $this->fo->id,
            'barangay_id' => $this->barangay->id, 'municipality_id' => $this->barangay->municipality_id,
            'issuing_agency' => 'DOLE', 'registration_number' => (string) Str::ulid(),
        ], $rows, ['approved_rows' => array_column($rows, 'row'), 'president_row' => 2]);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $history = DB::table('audit_logs')->where('actor_id', $this->admin->id);
        $initial = (clone $history)->where('event', 'association.established')->where('subject_id', $association->id)->sole();
        self::assertSame(['field_officer_id' => $this->fo->id], json_decode($initial->new_values, true));
        $appointment = $history->where('event', 'association.officer_appointed')->sole();
        self::assertSame($association->currentPresidentTerm->membership_id, $appointment->subject_id);
        self::assertSame(['position' => 'president'], json_decode($appointment->new_values, true));
    }

    public function test_phase7g_audit_access_filters_and_immutable_projection(): void
    {
        $this->getJson('/admin/audit-log')->assertUnauthorized();
        $this->getJson('/admin/reports')->assertUnauthorized();
        $this->getJson('/admin/reports/export/xlsx')->assertUnauthorized();
        $this->actingAs($this->fo)->getJson('/admin/audit-log')->assertForbidden();
        $this->get('/admin/audit-log/export')->assertForbidden();
        $this->actingAs($this->admin)->withSession(['development_preview' => true])->getJson('/admin/audit-log')->assertForbidden();
        $this->getJson('/admin/reports')->assertForbidden();
        $this->withSession(['development_preview' => false]);
        $project = $this->approve();
        $entry = ProjectAuditLog::where('project_id', $project->id)->where('action', 'approval_imported')->sole();
        $this->getJson('/admin/audit-log?actor_id='.$this->fo->id.'&q=approval%20imported')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 'project-'.$entry->id);
        $this->getJson('/admin/audit-log/project-'.$entry->id)->assertOk()->assertJsonMissingPath('new_values.approval_document_id')
            ->assertJsonPath('actor_id', $this->fo->id)->assertJsonPath('subject_id', $entry->record_id);
        $this->get('/admin/audit-log/project-'.$entry->id)->assertOk()->assertSee('Approval Imported');
        $this->getJson('/admin/audit-log?cursor=bad')->assertUnprocessable();
        $this->getJson('/admin/audit-log?from=2026-02-31')->assertUnprocessable();
        $this->getJson('/admin/audit-log?actor_id=1')->assertUnprocessable();
        $this->actingAs($this->secretary)->getJson('/admin/audit-log/project-'.$entry->id)->assertForbidden();
        $this->admin->forceFill(['is_active' => false])->save();
        $this->actingAs($this->admin)->getJson('/admin/audit-log')->assertForbidden();
        $this->actingAs($this->admin)->getJson('/admin/reports')->assertForbidden();
    }

    public function test_phase7g_audit_log_keeps_filters_and_shows_only_safe_changes(): void
    {
        $this->admin->first_name = '<em>Synthetic</em>';
        app(AuditRecorder::class)->record('membership.intake_changed', 'success', 'association', $this->association->id,
            ['open' => false], ['open' => true, 'password' => 'private-value'], $this->admin);
        $id = DB::table('audit_logs')->where('actor_id', $this->admin->id)->where('event', 'membership.intake_changed')->sole()->id;
        $filters = ['category' => 'associations', 'actor_id' => $this->admin->id, 'outcome' => 'success', 'q' => 'intake'];
        $page = $this->actingAs($this->admin)->get(route('admin.workspace.audit-log', $filters))->assertOk()
            ->assertSee('<h1>Audit Log</h1>', false)->assertSee('Membership Intake Changed')
            ->assertSee('<em>Synthetic</em>')->assertDontSee('<em>Synthetic</em>', false)
            ->assertSee('Remove actor filter')->assertSee('data-audit-detail', false);
        $snapshot = $page->viewData('filters');
        $page->assertSee(route('admin.workspace.audit-log', array_diff_key($snapshot, ['anchor_at' => true])))
            ->assertSee(route('admin.audit-logs.export', $snapshot))
            ->assertSee(route('admin.audit-logs.show', ['id' => $id] + $snapshot));
        $this->get(route('admin.audit-logs.show', ['id' => $id] + $snapshot))->assertOk()
            ->assertSee(route('admin.workspace.audit-log', $snapshot))->assertSee('data-audit-entry', false)
            ->assertSeeInOrder(['Before', 'After', 'Open', 'No', 'Yes'])->assertDontSee('private-value');
        $this->get(route('admin.workspace.audit-log', ['outcome' => 'denied'] + $snapshot))->assertOk()
            ->assertSee('No activity matches these filters.')->assertDontSee('Export CSV');
    }

    public function test_phase7g_audit_anchor_csv_and_transaction_integrity(): void
    {
        $audit = app(AuditRecorder::class);
        $this->admin->first_name = '=Synthetic';
        $before = DB::table('audit_logs')->count();
        DB::beginTransaction();
        $audit->record('membership.intake_changed', 'success', 'association', $this->association->id, ['open' => false], ['open' => true, 'password' => 'not-allowed'], $this->admin);
        $row = DB::table('audit_logs')->where('subject_id', $this->association->id)->sole();
        self::assertSame(['open' => false], json_decode($row->old_values, true));
        self::assertSame(['open' => true], json_decode($row->new_values, true));
        DB::rollBack();
        self::assertSame($before, DB::table('audit_logs')->count());
        $this->travelTo(now('Asia/Manila')->startOfDay()->subSecond());
        $audit->record('auth.login', actor: $this->admin);
        $this->travel(1)->seconds();
        for ($i = 0; $i < 28; $i++) {
            $audit->record('auth.login', actor: $this->admin);
        }
        $this->travelBack();
        $url = '/admin/audit-log?event=auth.login&from='.$this->today.'&actor_id='.$this->admin->id;
        $first = $this->actingAs($this->admin)->getJson($url)->assertOk()->assertJsonCount(25, 'data');
        $audit->record('auth.login', actor: $this->admin);
        $second = $this->getJson($first->json('next_page_url'))->assertOk()->assertJsonCount(3, 'data');
        self::assertCount(28, array_unique(array_merge(array_column($first->json('data'), 'id'), array_column($second->json('data'), 'id'))));
        $this->get('/admin/audit-log/export?actor_id='.$this->admin->id)->assertOk()->assertSee("'=Synthetic", false);
        foreach (['UPDATE audit_logs SET event=event', 'DELETE FROM audit_logs', 'TRUNCATE audit_logs'] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql));
                self::fail('History must be immutable.');
            } catch (QueryException $exception) {
                self::assertSame('P0001', $exception->getCode());
            }
        }
    }

    public function test_phase7g_authentication_and_failure_closed(): void
    {
        $this->postJson('/login', ['email' => $this->admin->email, 'password' => 'wrong'])->assertUnprocessable();
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.login', 'outcome' => 'failed', 'actor_id' => null]);
        $this->admin->forceFill(['password' => 'SyntheticPassword-7G'])->save();
        $credentials = ['email' => $this->admin->email, 'password' => 'SyntheticPassword-7G'];
        $this->post('/login', $credentials)->assertRedirect('/admin');
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.login', 'actor_id' => $this->admin->id]);
        $this->post('/logout')->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.logout', 'actor_id' => $this->admin->id]);
        DB::statement('ALTER TABLE audit_logs RENAME TO unavailable_audit_logs');
        DB::beginTransaction();
        try {
            $this->post('/login', $credentials)->assertStatus(503);
            $this->assertGuest();
        } finally {
            DB::rollBack();
        }
    }

    public function test_phase7g_report_ui_respects_workspace_and_officer_visibility(): void
    {
        $project = $this->approve();
        $filters = ['tab' => 'reports', 'project' => $project->id, 'period' => 'quarterly'];
        foreach ([
            [$this->admin, 'admin', true, true],
            [$this->fo, 'field-officer', true, true],
            [$this->dashboardOfficer('president', 'Marina'), 'member', false, false],
            [$this->dashboardOfficer('vice_president', 'Carla'), 'member', false, false],
            [$this->secretary, 'member', false, true],
            [$this->dashboardOfficer('treasurer', 'Lina'), 'member', true, false],
            [$this->formerSecretary, 'member', false, false],
        ] as [$actor, $workspace, $finance, $inventory]) {
            $route = $workspace.'.workspace.reports';
            $page = $this->actingAs($actor)->get(route($route, $filters))->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertSee('<h1>Reports and Analytics</h1>', false)
                ->assertSee('Jump to a section')->assertSee('Quarterly')
                ->assertSee('Comprehensive SAAD Report')->assertSee($project->project_code);
            $base = $page->viewData('filters');
            $page->assertSee(route($route, ['tab' => 'timeline'] + $base));
            if ($workspace === 'member') {
                $page->assertDontSee('Export PDF')->assertDontSee('Export XLSX')->assertDontSee('Status history');
            } else {
                foreach (['pdf', 'xlsx'] as $format) {
                    $page->assertSee(route($workspace.'.reports.export', ['format' => $format] + $base));
                }
            }
            if ($finance) {
                $page->assertSee('Sales and Revenue')->assertSee('Verified revenue (PHP)');
            } else {
                $page->assertDontSee('Sales and Revenue')->assertDontSee('Verified revenue (PHP)');
            }
            if ($inventory) {
                $page->assertSee('Delivery Accomplishment');
            } else {
                $page->assertDontSee('Delivery Accomplishment');
            }
            $diagnostics = $this->get(route($route, ['tab' => 'diagnostics'] + $filters))->assertOk()
                ->assertSee('Current project status')->assertSee('Activity by period');
            if ($finance) {
                $diagnostics->assertSee('Verified amounts by period (PHP)');
            } else {
                $diagnostics->assertDontSee('Verified amounts by period (PHP)');
            }
        }
    }

    public function test_phase7g_report_charts_only_show_recorded_values_and_reject_the_removed_tab(): void
    {
        [$project, , $treasurer] = $this->financeHarvest('15.125');
        $query = '?project='.$project->id;
        $page = $this->actingAs($this->fo)->get('/field-officer/reports'.$query)->assertOk()
            ->assertSee('Harvest by period')->assertSee('15.125')->assertSee('Verified amounts by period (PHP)')
            ->assertSee('rp-ring')->assertSee('Current issue status')
            ->assertDontSee('Predictive analytics')->assertDontSee('Forecasts')->assertDontSee('Projected totals');
        self::assertSame(['harvest', 'finance'], array_keys($page->viewData('charts')));
        self::assertSame('Verified sales', $page->viewData('charts')['finance']['columns']['revenue'][0]);
        $this->getJson('/field-officer/reports'.$query.'&tab=forecasts')->assertUnprocessable()->assertJsonValidationErrors('tab');

        $member = $this->actingAs($this->secretary)->get('/member/reports'.$query)->assertOk()
            ->assertSee('15.125')->assertDontSee('Verified amounts by period (PHP)')->assertDontSee('Verified expenses');
        self::assertArrayNotHasKey('finance', $member->viewData('charts'));
        $this->actingAs($treasurer)->get('/member/reports'.$query)->assertOk()->assertSee('Verified amounts by period (PHP)');
        $this->actingAs($this->otherSecretary)->get('/member/reports'.$query)->assertNotFound();
        $this->actingAs($this->formerFo)->get('/field-officer/reports'.$query)->assertNotFound();
    }

    public function test_phase7g_report_dashboard_and_timeline_search_stay_scoped(): void
    {
        [$project, , $treasurer, $harvest] = $this->financeHarvest('125.125');
        $sales = $this->financeHarvestUrl($project, $harvest).'/sales';
        $id = $this->actingAs($treasurer)->postJson($sales, $this->salePayload('10'))->assertCreated()->json('id');
        $this->actingAs($this->fo)->postJson($this->financeUrl($project)."/sales/$id/review", $this->reviewPayload($id))->assertNoContent();
        $url = '/field-officer/reports?project='.$project->id;
        $this->actingAs($this->fo)->get($url)->assertOk()
            ->assertSee('Project overview')->assertSee('Delivery accomplishment')
            ->assertSee('Verified amounts by period (PHP)')->assertSee('Commodity performance')
            ->assertSee('125.125')->assertSee('data-chart="bar"', false)->assertSee('data-chart="line"', false);
        $events = $this->get($url.'&tab=timeline&q=harvest')->assertOk()
            ->assertSee('Search timeline')->viewData('dashboard')['timeline']['rows'];
        self::assertSame(['Harvest recorded'], array_column($events, 'event'));
        $empty = $this->get($url.'&tab=timeline&q=unknown-event')->assertOk();
        self::assertSame([], $empty->viewData('dashboard')['timeline']['rows']);
        self::assertNotEmpty($empty->viewData('events')['rows']);
        $this->getJson($url.'&tab=timeline&q='.str_repeat('a', 101))->assertUnprocessable();
        $this->actingAs($this->secretary)->get('/member/reports?project='.$project->id)->assertOk()
            ->assertSee('Delivery accomplishment')->assertDontSee('Verified amounts by period (PHP)')
            ->assertDontSee('Reports &amp; exports', false);
        $this->actingAs($this->otherSecretary)->get('/member/reports?tab=timeline&q=harvest&project='.$project->id)->assertNotFound();
    }

    public function test_phase7g_scoped_reporting_uses_effective_rows_and_verified_amounts(): void
    {
        [$project,$cycle,$treasurer,$harvest] = $this->financeHarvest();
        app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Final, $this->today, '25.125');
        $url = $this->financeHarvestUrl($project, $harvest);
        $finance = $this->financeUrl($project);
        $this->actingAs($treasurer);
        $ids = [];
        foreach (['10', '15', '5'] as $kg) {
            $ids[] = $this->postJson("$url/sales", $this->salePayload($kg))->assertCreated()->json('id');
        }
        $this->postJson("$url/uses", $this->usePayload('20'))->assertCreated();
        $expense = $this->postJson("$finance/expenses", $this->expensePayload('120.25') + ['cycle_id' => $cycle->id])->assertCreated()->json('id');
        $this->actingAs($this->fo);
        foreach (array_slice($ids, 0, 2) as $id) {
            $this->postJson("$finance/sales/$id/review", $this->reviewPayload($id))->assertNoContent();
        }
        $this->postJson("$finance/expenses/$expense/review", $this->reviewPayload($expense))->assertNoContent();
        $filters = ['project' => $project->id, 'from' => $this->today, 'to' => $this->today, 'period' => 'quarterly'];
        $data = app(Analytics::class)->build($this->fo, $filters);
        self::assertSame('2500.00', $data['report']['summary'][5][1]);
        self::assertSame('120.25', $data['report']['summary'][6][1]);
        self::assertSame('125.125', $data['sections']['commodity']['rows'][0]['harvest']);
        self::assertSame('0.5 fish/m³', $data['sections']['cycles']['rows'][0]['density']);
        self::assertCount(4, $data['sections']['sales']['rows']);
        self::assertSame('100.000', $data['sections']['delivery']['rows'][0]['received']);
        $this->get('/field-officer/reports?'.http_build_query($filters))->assertOk()->assertSee('2500.00');
        $this->actingAs($this->admin);
        foreach (array_keys(config('reports.types')) as $type) {
            $this->get('/admin/reports?tab=reports&report='.$type.'&project='.$project->id)->assertOk()->assertSee('2500.00');
        }
        $this->getJson('/admin/reports?role=admin')->assertUnprocessable();
        $this->getJson('/admin/reports?from=2026-02-02&to=2026-01-01')->assertUnprocessable();
        $this->getJson('/admin/reports?project='.Str::uuid())->assertNotFound();
        $this->actingAs($this->formerFo)->get('/field-officer/reports?project='.$project->id)->assertNotFound();
        $this->get('/field-officer/reports/export/pdf?association='.$project->association_id)->assertNotFound();
        $this->actingAs($this->secretary)->get('/member/reports?project='.$project->id)->assertOk()->assertDontSee('2500.00');
        $this->get('/member/reports?report=sales')->assertForbidden();
        $this->get('/admin/reports/export/xlsx')->assertForbidden();
        $this->actingAs($this->otherSecretary)->get('/member/reports?project='.$project->id)->assertNotFound();
        $this->actingAs($treasurer)->get('/member/reports?report=sales&project='.$project->id)->assertOk()->assertSee('2500.00');

        $path = "$finance/sales/".$ids[0];
        $verified = ProjectHarvestSale::findOrFail($ids[0])->entry_version;
        $this->postJson("$path/changes", $this->financeOperation(['kind' => 'withdrawal', 'entry_version' => $verified, 'reason' => 'Cancelled sale']))->assertNoContent();
        $change = ProjectFinanceChange::where('sale_id', $ids[0])->sole();
        $this->actingAs($this->fo)->postJson("$path/changes/{$change->id}/decision", $this->financeOperation(['decision' => 'approve', 'reason' => 'Confirmed cancellation']))->assertNoContent();
        $updated = app(Analytics::class)->build($this->admin, $filters);
        self::assertSame('1500.00', $updated['report']['summary'][5][1]);
        self::assertSame('1500.00', $updated['sections']['amounts']['rows'][0]['revenue']);
        self::assertSame(count($updated['events']['rows']), $updated['series']->sum('actual'));
    }

    public function test_phase7g_reconciles_held_and_replaced_receipts(): void
    {
        $project = app(ApprovalImport::class)->import($this->fo, $this->association, $this->commodity, $this->pdf('split'), $this->review('1000'));
        $url = $this->receiptUrl($project, $this->input($project));
        $this->actingAs($this->secretary)->postJson($url, ['quantity' => 400] + $this->receiptPayload())->assertCreated();
        $id = $this->postJson($url, ['quantity' => 800] + $this->receiptPayload())->assertCreated()->json('id');
        $delivery = fn () => app(Analytics::class)->build($this->admin, ['project' => $project->id])['sections']['delivery']['rows'][0];
        self::assertSame('1000.000', $delivery()['received']);
        self::assertSame('200.000', $delivery()['held']);
        $this->actingAs($this->fo)->postJson("$url/$id/actions/correct_verify", $this->inventoryChange(['quantity' => '150', 'reason' => 'Physical count']))->assertCreated();
        $row = $delivery();
        self::assertSame('1150.000', $row['received']);
        self::assertSame('150.000', $row['accepted_excess']);
        self::assertSame('0', $row['held']);
        self::assertSame('0.000', $row['remaining']);
    }

    public function test_phase7g_loss_closure_does_not_fabricate_yield(): void
    {
        [$project,$cycle,$treasurer,$url,$data] = $this->lossFixture();
        $id = $this->actingAs($treasurer)->postJson($url, $data)->assertCreated()->json('id');
        $this->confirmRemaining($cycle, $id);
        $sections = app(Analytics::class)->build($this->admin, ['project' => $project->id])['sections'];
        self::assertSame($this->today, $sections['cycles']['rows'][0]['loss']);
        self::assertSame([], $sections['commodity']['rows']);
        self::assertSame([], $sections['harvest']['rows']);
    }

    public function test_phase7g_missing_historical_dimensions_and_empty_period(): void
    {
        [$project,,$unit] = $this->production();
        app(Stocking::class)->register($this->fo, $project, $unit, $this->yesterday, 10, 'Verified history', ProjectFundingSource::Saad);
        $analytics = app(Analytics::class);
        $filters = ['project' => $project->id];
        $cycle = $analytics->build($this->admin, $filters)['sections']['cycles']['rows'][0];
        self::assertSame('Historical', $cycle['origin']);
        self::assertSame('Unavailable', $cycle['dimensions']);
        self::assertSame('Unavailable', $cycle['density']);
        $empty = $analytics->build($this->admin, $filters + ['to' => '2001-01-01']);
        self::assertSame([], $empty['events']['rows']);
        self::assertNull($empty['report']['summary'][5][1]);
    }
}
