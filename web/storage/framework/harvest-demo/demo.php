<?php

declare(strict_types=1);

use App\Models\Association;
use App\Models\Commodity;
use App\Models\OfficerTerm;
use App\Models\Project;
use App\Models\ProjectApprovalDocument;
use App\Models\ProjectAuditLog;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectInput;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\Project\ApprovalImport;
use App\Services\Project\DomainRuleException;
use App\Services\Project\Harvests;
use App\Services\Project\InputReceipts;
use App\Services\Project\Issues;
use App\Services\Project\ProductionCycles;
use App\Services\Project\ProductionOperation;
use App\Services\Project\Sites;
use App\Services\Project\Stocking;
use App\Services\Project\Units;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;

const DEMO_REF = 'ASSOCMAP-SYNTH-HARVEST-5D2-V1';
const DEMO_NAME = 'Milkfish Cage Culture [Synthetic Harvest Demo]';
const DEMO_SITE = 'Synthetic Coastal Production Site';
const STOCKED_ON = '2026-09-01';
const SCENARIOS = [
    'Cage 01' => [8500, 'growing', '850.000', null, [['partial', '350', '2026-12-10'], ['partial', '500', '2026-12-20']]],
    'Cage 02' => [5500, 'completed', '1100.000', null, [['partial', '400', '2026-12-12'], ['final', '700', '2026-12-20']]],
    'Cage 03' => [4500, 'lost', '0.000', '2026-12-21', [['final', '0', '2026-12-23']]],
    'Cage 04' => [5000, 'completed', '300.000', '2026-12-22', [['partial', '300', '2026-12-15'], ['final', '0', '2026-12-23']]],
];

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function verifyConnection(): void
{
    $settings = config('database.connections.pgsql');
    check(config('database.default') === 'pgsql' && empty($settings['url'])
        && [$settings['host'], (string) $settings['port'], $settings['database'], $settings['username'], $settings['sslmode'], $settings['search_path']]
        === ['127.0.0.1', '55433', 'assocmap_phase1_test', 'assocmap_phase1_test', 'disable', 'assocmap'], 'Unexpected Laravel DB configuration.');
    check(config('filesystems.private_uploads') === 'local' && config('filesystems.disks.local.driver') === 'local', 'Approval storage must be local.');
    $actual = DB::selectOne('select current_database() as db, host(inet_server_addr()) as host, inet_server_port() as port,
        current_user as role, current_schema() as schema, (select ssl from pg_stat_ssl where pid = pg_backend_pid()) as ssl');
    check([$actual->db, $actual->host, (int) $actual->port, $actual->role, $actual->schema, (bool) $actual->ssl]
        === ['assocmap_phase1_test', '127.0.0.1', 55433, 'assocmap_phase1_test', 'assocmap', false], 'Unexpected PostgreSQL session.');
}

function snapshotRows(): array
{
    $tables = DB::select("select tablename from pg_tables where schemaname = 'assocmap' order by tablename");
    $snapshot = [];
    foreach ($tables as $table) {
        $name = $table->tablename;
        check(preg_match('/\A[a-z_0-9]+\z/', $name) === 1, 'Unexpected table name.');
        $records = DB::select('select md5(to_jsonb(t)::text) as digest, count(*) as copies from assocmap."'.$name.'" t group by 1 order by 1');
        $snapshot[$name] = array_column($records, 'copies', 'digest');
    }
    check(count($snapshot) === 53 && array_sum($snapshot['migrations'] ?? []) === 46, 'Retained table or ledger size changed.');

    return $snapshot;
}

function validatePreservation(array $before, array $after): array
{
    check(array_keys($before) === array_keys($after) && $before['migrations'] === $after['migrations'], 'Table inventory or migration ledger changed.');
    $changes = [];
    foreach ($before as $table => $rows) {
        foreach ($rows as $hash => $copies) {
            check(($after[$table][$hash] ?? 0) >= $copies, "An existing row changed in {$table}.");
        }
        $added = array_sum($after[$table]) - array_sum($rows);
        if ($added > 0) {
            $changes[$table] = $added;
        }
    }

    return $changes;
}

function summarizeBaseline(array $snapshot): array
{
    return array_map(fn (array $rows) => ['count' => (int) array_sum($rows), 'digest' => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR))], $snapshot);
}

function stableKey(string $action): string
{
    return Uuid::uuid5(Uuid::NAMESPACE_URL, 'https://assocmap.invalid/demo/'.DEMO_REF.'/'.$action)->toString();
}

function operation(string $name, string $action, array $data): ProductionOperation
{
    return new ProductionOperation(stableKey($name), $action, $data);
}

function officer(Association $association, string $role, string $today): User
{
    return OfficerTerm::query()->where('association_id', $association->id)->where('position', $role)
        ->currentOn($today)->with('membership.user')->sole()->membership->user;
}

function demoActors(Association $association): array
{
    $today = now('Asia/Manila')->toDateString();

    return [
        'admin' => User::query()->where('role', 'admin')->where('status', 'active')->sole(),
        'field_officer' => $association->currentFieldAssignment()->with('officer')->sole()->officer,
        'secretary' => officer($association, 'secretary', $today),
        'treasurer' => officer($association, 'treasurer', $today),
    ];
}

function inspectDemo(Project $project, User $treasurer, User $admin): array
{
    $project->refresh();
    check($project->workflow_status === ProjectStatus::Ongoing, 'The demo project is not Ongoing.');
    check($project->approvalDocument->reference_number === DEMO_REF
        && Storage::disk('local')->exists($project->approvalDocument->storage_key), 'Synthetic approval marker or local document unavailable.');
    $site = $project->sites()->sole();
    check($site->name === DEMO_SITE && $site->published_at === null, 'Demo site is missing or published.');
    check($project->units()->count() === 4 && $project->cycles()->count() === 4, 'Unexpected demo unit or cycle count.');
    $input = ProjectInput::query()->visibleTo($admin)->where('project_id', $project->id)->sole();
    $balance = app(InputReceipts::class)->balance($admin, $project, $input);
    check($balance['received'] === '24000.000' && $balance['utilized'] === '23500.000' && $balance['available'] === '500.000', 'Unexpected demo stocking balance.');
    $eligible = app(Stocking::class)->eligibleInputs($treasurer, $project)->getCollection()->sole();
    check($eligible->id === $input->id && $eligible->available === '500.000', 'Treasurer stocking balance does not match.');
    $ready = app(Stocking::class)->readyUnits($treasurer, $project)->getCollection()->pluck('label')->sort()->values()->all();
    check($ready === ['Cage 02', 'Cage 03', 'Cage 04'], 'Unexpected demo unit occupancy.');
    $result = [];
    foreach (SCENARIOS as $cage => [$stockCount, $status, $total, $incident, $entries]) {
        $unit = $site->units()->where('label', $cage)->sole();
        $cycle = $unit->cycles()->sole();
        $history = app(Harvests::class)->history($treasurer, $project, $cycle)
            ->getCollection()->sortBy(fn ($record) => $record->harvest_date->toDateString())->values();
        $performance = app(Harvests::class)->performance($treasurer, $project, $cycle);
        $expectedLabel = match ($cage) {
            'Cage 01' => null,
            'Cage 03' => 'Total Production Loss',
            default => 'Below Estimate',
        };
        check($cycle->cycle_number === 1 && $cycle->started_on->toDateString() === STOCKED_ON && $cycle->stocked_count === $stockCount
            && $performance['status'] === $status && $performance['total_kg'] === $total
            && $performance['performance'] === $expectedLabel && $history->count() === count($entries), "Scenario mismatch for {$cage}.");
        $loss = app(Harvests::class)->documentedLoss($treasurer, $project, $cycle);
        check($loss?->incident_on?->toDateString() === $incident, "Loss mismatch for {$cage}.");
        $harvests = [];
        foreach ($entries as $i => [$kind, $quantity, $date]) {
            $record = $history[$i];
            check($record->kind->value === $kind && $record->harvest_date->toDateString() === $date
                && $record->quantity === $quantity.'.000' && $record->voided_at === null
                && $record->loss_issue_id === ($quantity === '0' ? $loss?->id : null), "Harvest history mismatch for {$cage}.");
            foreach (['project_harvest_sales', 'project_harvest_uses'] as $table) {
                check(! DB::table($table)->where('harvest_id', $record->id)->exists(), 'Demo harvest has downstream finance.');
            }
            $operation = ProjectAuditLog::query()->visibleTo($admin)->where('project_id', $project->id)
                ->where('action', 'harvest_recorded')->where('record_id', $record->id)
                ->where('new_values->operation_key', stableKey("harvest/{$cage}/{$i}"))->count();
            check($operation === 1, 'Harvest operation audit missing or duplicated.');
            $harvests[] = ['id' => $record->id, 'kind' => $kind, 'date' => $date, 'kg' => $record->quantity];
        }
        $result[$cage] = [
            'cycle_id' => $cycle->id, 'status' => $status, 'stocked' => $stockCount,
            'expected_kg' => $cycle->expected_kg, 'available_kg' => $total, 'performance' => $performance['performance'],
            'timing' => $performance['timing'], 'loss_on' => $incident, 'harvests' => $harvests,
        ];
    }
    foreach (['project_expenses', 'project_investment_plans'] as $table) {
        check(! DB::table($table)->where('project_id', $project->id)->exists(), 'Demo project has financial records.');
    }

    return ['association' => $project->association->name, 'project' => $project->project_name, 'project_id' => $project->id,
        'project_code' => $project->project_code, 'project_status' => $project->workflow_status->value, 'site' => $site->name, 'cycles' => $result];
}

if (defined('ASSOCMAP_DEMO_LIBRARY')) {
    return;
}

$step = 'bootstrap';
$approvalCandidate = null;
$committed = false;
try {
    check(getenv('APP_ENV') === 'disposable' && getenv('PRIVATE_UPLOADS_DISK') === 'local', 'Launch through the guarded disposable runner.');
    $web = dirname(__DIR__, 3);
    require $web.'/vendor/autoload.php';
    $app = require $web.'/bootstrap/app.php';
    check(! $app->configurationIsCached(), 'Laravel configuration is cached.');
    $app->make(Kernel::class)->bootstrap();
    verifyConnection();
    check(now('Asia/Manila')->toDateString() >= '2026-12-23', 'The demo includes a date later than today in Asia/Manila.');
    $mode = $argv[1] ?? '';
    check(in_array($mode, ['create', 'verify'], true), 'Specify create or verify.');
    if ($mode === 'verify') {
        $step = 'fresh verification';
        $project = Project::query()->where('project_name', DEMO_NAME)->sole();
        $roles = demoActors($project->association);
        $baseline = summarizeBaseline(snapshotRows());
        echo json_encode(['demo' => inspectDemo($project, $roles['treasurer'], $roles['admin']), 'retained_baseline' => $baseline], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL;
        exit;
    }

    $result = DB::transaction(function () use (&$step, &$approvalCandidate): array {
        DB::selectOne('select pg_advisory_xact_lock(714593021, 502)');
        $before = snapshotRows();
        $step = 'identify isolated project and officers';
        $project = Project::query()->where('project_name', DEMO_NAME)->first();
        $association = $project?->association ?? Association::query()->where('name', 'Synthetic association 1')->whereNull('archived_at')->sole();
        $roles = demoActors($association);
        ['admin' => $admin, 'field_officer' => $fo, 'secretary' => $secretary, 'treasurer' => $treasurer] = $roles;
        $created = $project === null;
        if ($created) {
            check($admin->can('create', Commodity::class), 'No authorized commodity administrator.');
            $commodity = Commodity::query()->firstOrCreate(['name' => 'Milkfish']);
            check($fo->can('create', [Project::class, $association]) && $secretary->hasVerifiedAssociationIdentity()
                && $treasurer->hasVerifiedAssociationIdentity(), 'Synthetic recording roles unavailable.');
            check(! ProjectApprovalDocument::query()->where('reference_number', DEMO_REF)->exists(), 'Demo approval reference already exists on another project.');
            $step = 'canonical approval import';
            $template = file_get_contents(base_path('../docs/testing/alcantara-synthetic-project-approval.pdf'));
            check(is_string($template), 'Required synthetic approval source is unavailable.');
            $pdf = UploadedFile::fake()->createWithContent('synthetic-harvest-demo-approval.pdf', $template."\n% ".DEMO_REF."\n");
            $project = app(ApprovalImport::class)->import($fo, $association, $commodity, $pdf, [
                'approved' => true, 'program_year' => 2026, 'project_name' => DEMO_NAME, 'production_system' => 'Cage culture',
                'production_unit' => 'kg', 'target_units' => '4', 'unit_label' => 'cages', 'expected_project_id' => null,
                'reference_number' => DEMO_REF, 'issue_date' => '2026-08-25',
                'lines' => [[
                    'item' => 'Milkfish fingerlings', 'unit' => 'pieces', 'quantity' => '24000',
                    'source_allocation' => 'Synthetic harvest demo allocation', 'category' => 'stocking_material',
                ]],
            ]);
            $approvalCandidate = $project->approvalDocument->storage_key;
            $step = 'canonical forecast, receipt, site and units';
            $forecasts = app(ProductionCycles::class);
            check($forecasts->currentDefaults($admin, $project) === null, 'A non-demo forecast default already exists for this commodity and system.');
            $forecasts->defaults($admin, $project, '0.8', '0.4', 120, operation('defaults', 'saveDefaults', [
                'target' => null, 'survival_fraction' => '0.8', 'expected_kg_each' => '0.4', 'culture_duration_days' => '120',
            ]));
            $step = 'canonical delivery receipt';
            $input = ProjectInput::query()->visibleTo($secretary)->where('project_id', $project->id)->sole();
            app(InputReceipts::class)->record($secretary, $project, $input, STOCKED_ON, '24000', 'pieces',
                'Synthetic demo receiver', operationKey: stableKey('receipt'));
            $site = app(Sites::class)->placePin($fo, $project, $association->barangay, DEMO_SITE, 123.95, 10.30, stableKey('site'));
            $units = app(Units::class);
            $stocking = app(Stocking::class);
            $harvests = app(Harvests::class);
            foreach (SCENARIOS as $cage => [$count, , , $incident, $entries]) {
                $step = "canonical workflow for {$cage}";
                $unit = $units->create($fo, $project, $site, $cage, 'Cage');
                $units->inspect($fo, $project, $site, $unit, '2026-08-31', 'Synthetic demo inspection: cage and moorings ready.', stableKey("inspection/{$cage}"));
                $notes = 'Synthetic demo stocking from the isolated Milkfish delivery.';
                $cycle = $stocking->record($treasurer, $project, $unit, $input, STOCKED_ON, $count, $notes, operation: operation("stock/{$cage}", 'stock', [
                    'target' => $unit->id, 'input_id' => $input->id, 'stocked_on' => STOCKED_ON, 'stocked_count' => (string) $count, 'notes' => $notes,
                ]));
                $loss = null;
                foreach ($entries as $i => [$kind, $quantity, $date]) {
                    if ($quantity === '0') {
                        $title = 'Synthetic weather-related production loss in '.$cage;
                        $description = 'Demo incident: severe weather caused mortality of the remaining stock.';
                        $loss = app(Issues::class)->report($secretary, $project, 'production_loss', $title, $incident, $description, ['cycle_id' => $cycle],
                            operation: operation("loss/{$cage}", 'harvest_reportLoss', [
                                'cycle' => $cycle->id, 'harvest' => null, 'title' => $title, 'incident_on' => $incident, 'description' => $description,
                            ]));
                    }
                    $harvests->record($treasurer, $project, $cycle, ProjectHarvestKind::from($kind), $date, $quantity, loss: $loss,
                        operation: operation("harvest/{$cage}/{$i}", 'harvest_store', [
                            'cycle' => $cycle->id, 'harvest' => null, 'kind' => $kind, 'harvest_date' => $date, 'quantity' => $quantity,
                        ] + ($loss ? ['loss_issue_id' => $loss->id] : [])));
                }
            }
        }
        $step = 'verify scenarios and preserved rows before commit';
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $demo = inspectDemo($project, $treasurer, $admin);
        $after = snapshotRows();
        $changes = validatePreservation($before, $after);
        $allowed = ['commodities', 'project_approval_documents', 'projects', 'project_inputs', 'project_input_receipts',
            'project_receipt_operations', 'project_sites', 'project_units', 'project_unit_inspections', 'project_production_defaults',
            'project_production_cycles', 'project_stockings', 'project_harvests', 'project_issues', 'project_audit_logs'];
        check(! array_diff(array_keys($changes), $allowed) && ($created || $changes === []), 'Unexpected table additions or a rerun changed data.');

        return ['created' => $created, 'demo' => $demo, 'added_rows' => $changes,
            'previous_baseline' => summarizeBaseline($before), 'retained_baseline' => summarizeBaseline($after)];
    });
    $committed = true;
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL;
} catch (Throwable $failure) {
    if (! $committed && $approvalCandidate !== null && ! ProjectApprovalDocument::query()->where('storage_key', $approvalCandidate)->exists()) {
        Storage::disk('local')->delete($approvalCandidate);
    }
    $message = in_array(get_class($failure), [RuntimeException::class, DomainRuleException::class], true) ? ': '.$failure->getMessage() : '';
    fwrite(STDERR, "Demo operation failed during {$step} (".get_class($failure)."){$message}".PHP_EOL);
    exit(1);
}
