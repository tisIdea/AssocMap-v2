<?php

use App\Support\TestDatabaseTarget;
use Dotenv\Dotenv;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Support\Str;
use Tests\Support\TestEnvironmentGuard;

// After separate authorization, run db:show --env=disposable from web first.
// Then run C:/php8427/php.exe ../docs/testing/phase5f1-training-preservation.php.
// Use the idle pre-migration disposable database. Only existing project and association IDs serve as fixture anchors.

function requireTrainingRehearsal(bool $condition, string $message): void
{
    if (! $condition) {
        throw new LogicException($message);
    }
}

function trainingRehearsalConnection(string $web): Connection
{
    TestEnvironmentGuard::assertProcessIsSafe();
    $settings = Dotenv::parse(file_get_contents($web.'/.env.disposable'));
    $expected = [
        'DB_CONNECTION' => 'pgsql',
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '55433',
        'DB_DATABASE' => 'assocmap_phase1_test',
        'DB_USERNAME' => 'assocmap_phase1_test',
        'DB_SSLMODE' => 'disable',
    ];
    foreach ($expected as $key => $value) {
        requireTrainingRehearsal(($settings[$key] ?? null) === $value, "Unexpected disposable setting ($key).");
    }
    requireTrainingRehearsal(($settings['DB_URL'] ?? '') === '', 'The disposable DB_URL must be empty.');

    putenv('DB_TEST_DATABASE_NAME=assocmap_phase1_test');
    $_ENV['DB_TEST_DATABASE_NAME'] = $_SERVER['DB_TEST_DATABASE_NAME'] = 'assocmap_phase1_test';
    $app = require $web.'/bootstrap/app.php';
    TestEnvironmentGuard::assertConfigIsUncached($app);
    $app->instance(LoadEnvironmentVariables::class, new class extends LoadEnvironmentVariables
    {
        public function bootstrap(Application $app): void {}
    });
    $app->afterBootstrapping(LoadConfiguration::class, function (Application $app) use ($settings): void {
        $connection = [
            'driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => '55433',
            'database' => 'assocmap_phase1_test', 'username' => 'assocmap_phase1_test',
            'password' => $settings['DB_PASSWORD'] ?? '', 'search_path' => 'assocmap',
            'sslmode' => 'disable', 'url' => null, 'charset' => 'utf8',
            'options' => [PDO::ATTR_TIMEOUT => 3],
        ];
        TestDatabaseTarget::assertDisposable($connection);
        $app['config']->set([
            'database.default' => 'pgsql',
            'database.connections' => ['pgsql' => $connection],
        ]);
    });
    $app->make(Kernel::class)->bootstrap();

    $db = $app['db']->connection();
    $identity = $db->selectOne(<<<'SQL'
        SELECT host(inet_server_addr()) AS host, inet_server_port() AS port,
            current_database() AS database, current_user AS role, current_schema() AS schema,
            ssl FROM pg_stat_ssl WHERE pid = pg_backend_pid()
        SQL);
    requireTrainingRehearsal($identity !== null
        && [$identity->host, (int) $identity->port, $identity->database, $identity->role, $identity->schema, $identity->ssl]
            === ['127.0.0.1', 55433, 'assocmap_phase1_test', 'assocmap_phase1_test', 'assocmap', false],
        'The PostgreSQL session differs from the approved disposable target.');

    return $db;
}

function trainingRehearsalSnapshot(Connection $db): array
{
    $snapshot = [];
    foreach (['project_trainings', 'training_attendance', 'project_visits', 'projects', 'project_audit_logs',
        'project_receipt_operations', 'memberships', 'users', 'migrations'] as $table) {
        $snapshot[$table] = (array) $db->selectOne("
            SELECT count(*) AS rows, md5(coalesce(string_agg(to_jsonb(t)::text, E'\\n' ORDER BY to_jsonb(t)::text), '')) AS digest
            FROM assocmap.{$table} t
        ");
    }

    return $snapshot;
}

function rehearseTrainingPreservation(Connection $db, string $web): void
{
    $migrationName = '2026_12_23_000001_add_project_training_scheduling';
    requireTrainingRehearsal(! $db->table('migrations')->where('migration', $migrationName)->exists()
        && ! $db->getSchemaBuilder()->hasColumn('project_trainings', 'status'),
        'The rehearsal requires the pre-migration schema.');
    $baseline = trainingRehearsalSnapshot($db);
    $migration = require $web.'/database/migrations/'.$migrationName.'.php';

    $db->beginTransaction();
    try {
        $project = $db->table('projects')->orderBy('id')->first(['id', 'association_id']);
        requireTrainingRehearsal($project !== null, 'A retained demo project is required as a fixture anchor.');
        $officer = (string) Str::uuid7();
        $canceller = (string) Str::uuid7();
        foreach ([$officer, $canceller] as $actor) {
            $db->table('users')->insert([
                'id' => $actor, 'first_name' => 'Synthetic', 'last_name' => 'Rehearsal',
                'staff_role' => 'field_officer', 'role' => 'field_officer',
                'email' => "$actor@example.invalid", 'password' => 'disabled-test-account',
            ]);
        }

        $membership = (string) Str::uuid7();
        $db->table('memberships')->insert([
            'id' => $membership, 'association_id' => $project->association_id,
            'first_name' => 'Synthetic', 'last_name' => 'Attendee', 'sex' => 'female', 'joined_on' => '2026-12-01',
        ]);
        $training = [
            'id' => (string) Str::uuid7(), 'project_id' => $project->id, 'association_id' => $project->association_id,
            'held_on' => '2026-12-11', 'title' => 'Synthetic historical training', 'recorded_by' => $officer,
            'covered_role' => 'secretary', 'fallback_reason' => 'Synthetic fallback',
        ];
        $attendance = (string) Str::uuid7();
        $visit = (string) Str::uuid7();
        $db->table('project_trainings')->insert($training);
        $db->table('training_attendance')->insert([
            'id' => $attendance, 'association_id' => $project->association_id, 'training_id' => $training['id'],
            'membership_id' => $membership, 'recorded_by' => $officer,
        ]);
        $db->table('project_visits')->insert([
            'id' => $visit, 'project_id' => $project->id, 'field_officer_id' => $officer,
            'visit_date' => '2026-12-12', 'observations' => 'Synthetic observation',
            'recommendations' => 'Synthetic recommendation', 'follow_up_date' => '2026-12-19',
        ]);
        $fixtureSnapshot = trainingRehearsalSnapshot($db);
        $history = (array) $db->table('project_trainings')->find($training['id']);
        $rls = $db->selectOne("SELECT relrowsecurity, relforcerowsecurity FROM pg_class WHERE oid = 'assocmap.project_trainings'::regclass");

        $migration->up();
        $legacy = (array) $db->table('project_trainings')->find($training['id']);
        $historicalDefaults = [
            'scheduled_on' => null, 'scheduled_time' => null, 'description' => null, 'venue' => null,
            'status' => 'Completed', 'cancellation_reason' => null, 'cancelled_by' => null, 'cancelled_at' => null,
        ];
        requireTrainingRehearsal(array_intersect_key($legacy, $history) === $history
            && array_intersect_key($legacy, $historicalDefaults) === $historicalDefaults,
            'Historical values or schedule defaults changed.');
        $unchanged = array_diff_key($fixtureSnapshot, ['project_trainings' => true]);
        requireTrainingRehearsal(array_intersect_key(trainingRehearsalSnapshot($db), $unchanged) === $unchanged,
            'An unrelated data or ledger digest changed during upgrade.');
        requireTrainingRehearsal($rls == $db->selectOne("SELECT relrowsecurity, relforcerowsecurity FROM pg_class WHERE oid = 'assocmap.project_trainings'::regclass"),
            'Training row security flags changed.');

        $scheduled = [
            'id' => (string) Str::uuid7(), 'project_id' => $project->id, 'association_id' => $project->association_id,
            'title' => 'Synthetic scheduled training', 'recorded_by' => $officer, 'status' => 'Scheduled',
            'scheduled_on' => '2026-12-30', 'scheduled_time' => '09:00',
            'description' => 'Synthetic objectives', 'venue' => 'Synthetic venue',
            'submitted_at' => '2026-12-23 17:00:00+08',
        ];
        $cancelled = array_replace($scheduled, [
            'status' => 'Cancelled', 'cancelled_by' => $canceller,
            'cancelled_at' => '2026-12-29 23:59:59+08', 'cancellation_reason' => 'Synthetic cancellation',
        ]);
        foreach (['Scheduled' => $scheduled, 'Cancelled' => $cancelled] as $status => $row) {
            $db->beginTransaction();
            try {
                $db->table('project_trainings')->insert($row);
                try {
                    $migration->down();
                    throw new LogicException('Rollback unexpectedly accepted a '.$status.' row.');
                } catch (RuntimeException $failure) {
                    requireTrainingRehearsal($failure->getMessage() === 'Rollback refused while scheduled or cancelled training records exist.',
                        'Rollback failed for a reason other than the expected data guard.');
                }
                requireTrainingRehearsal($db->table('project_trainings')->where('id', $row['id'])->value('status') === $status,
                    'Rejected rollback failed to preserve the '.$status.' row.');
            } finally {
                $db->rollBack(1);
            }
        }

        foreach ([
            ['unknown status', $scheduled, ['status' => 'Past'], '23514'],
            ['missing time', $scheduled, ['scheduled_time' => null], '23514'],
            ['fictitious held date', $scheduled, ['held_on' => '2026-12-30'], '23514'],
            ['incomplete cancellation', $cancelled, ['cancelled_at' => null], '23514'],
            ['untrimmed reason', $cancelled, ['cancellation_reason' => ' reason '], '23514'],
            ['same-day cancellation', $cancelled, ['cancelled_at' => '2026-12-30 00:00:00+08'], '23514'],
            ['nonexistent canceller', $cancelled, ['cancelled_by' => (string) Str::uuid7()], '23503'],
        ] as [$case, $row, $overrides, $sqlState]) {
            try {
                $db->transaction(fn () => $db->table('project_trainings')->insert(array_replace($row, $overrides)));
                throw new LogicException("Invalid row accepted ($case).");
            } catch (QueryException $failure) {
                requireTrainingRehearsal($failure->getCode() === $sqlState, "Unexpected SQLSTATE ($case).");
            }
        }

        $migration->down();
        requireTrainingRehearsal(! $db->getSchemaBuilder()->hasColumn('project_trainings', 'status')
            && trainingRehearsalSnapshot($db) === $fixtureSnapshot,
            'Historical-only downgrade changed a fixture, schema capability or ledger digest.');
    } finally {
        $db->rollBack(0);
        requireTrainingRehearsal(trainingRehearsalSnapshot($db) === $baseline
            && ! $db->getSchemaBuilder()->hasColumn('project_trainings', 'status'),
            'The original data, ledger or schema capability differ after rollback.');
    }
}

try {
    $web = dirname(__DIR__, 2).'/web';
    require $web.'/vendor/autoload.php';
    rehearseTrainingPreservation(trainingRehearsalConnection($web), $web);
    fwrite(STDOUT, "Training schema preservation and rollback checks passed.\n");
} catch (Throwable $failure) {
    // Avoid exposing connection details, bindings or retained records in diagnostics.
    $message = $failure::class === LogicException::class ? $failure->getMessage() : $failure::class;
    fwrite(STDERR, "Training rehearsal failed: $message\n");
    exit(1);
}
