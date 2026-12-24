<?php

use App\Jobs\SendAccountMail;
use App\Models\AccountRole;
use App\Models\Association;
use App\Models\User;
use App\Services\Project\ApprovalReviews;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

require __DIR__.'/../../web/vendor/autoload.php';

$action = $argv[1] ?? '';
$role = match ($action) {
    'publish', 'read' => 'assocmap_web',
    'work' => 'assocmap_worker',
    default => throw new RuntimeException('Use publish, work or read.'),
};
$directory = realpath(getenv('PHASE6D5A_DIR') ?: '');
if ($directory === false || ! str_starts_with(basename($directory), 'assocmap-6d5a-runtime-')) {
    throw new RuntimeException('Use a dedicated temporary cluster directory.');
}

$app = require __DIR__.'/../../web/bootstrap/app.php';
$app->useEnvironmentPath($directory)->loadEnvironmentFrom('.env.rehearsal');
if ($app->configurationIsCached() || is_file($directory.'/.env.rehearsal')) {
    throw new RuntimeException('Rehearsal requires uncached, process-only configuration.');
}
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $failure): never {
    fwrite(STDERR, 'Rehearsal failed with '.get_class($failure).': '.
        ($failure instanceof RuntimeException && ! $failure instanceof QueryException
            ? $failure->getMessage() : 'Inspect the isolated rehearsal.').PHP_EOL);
    exit(1);
});
$config = config('database.connections.pgsql');
if ([config('database.default'), $config['host'], (string) $config['port'], $config['database'],
    $config['username'], $config['sslmode'], $config['search_path'], $config['url']]
    !== ['pgsql', '127.0.0.1', '55436', 'assocmap_runtime_test', $role, 'disable', 'assocmap, pg_temp', null]
    || config('app.env') !== 'testing' || config('queue.default') !== 'database'
    || config('cache.default') !== 'database' || config('cache.prefix') !== 'assocmap-cache-'
    || config('queue.connections.database.queue') !== 'default'
    || config('queue.connections.database.connection') !== null
    || config('cache.stores.database.connection') !== null || config('cache.stores.database.lock_connection') !== null
    || config('mail.default') !== 'array' || config('project-workflow.training_writes_enabled')) {
    throw new RuntimeException('Unexpected restricted rehearsal configuration.');
}
foreach (['PGHOSTADDR', 'PGSERVICE', 'PGSERVICEFILE', 'PGSYSCONFDIR', 'PGOPTIONS'] as $override) {
    if (getenv($override)) {
        throw new RuntimeException('Clear libpq overrides before rehearsal.');
    }
}
$identity = DB::selectOne("select current_database() as db, host(inet_server_addr()) as host, inet_server_port() as port,
    session_user as login, current_user as role, current_setting('search_path') as path");
if ([$identity->db, $identity->host, (int) $identity->port, $identity->login, $identity->role, $identity->path]
    !== ['assocmap_runtime_test', '127.0.0.1', 55436, $role, $role, 'assocmap, pg_temp']) {
    throw new RuntimeException('Unexpected PostgreSQL runtime identity.');
}
config(['filesystems.private_uploads' => 'local', 'filesystems.disks.local.root' => $directory.'/private']);
$stateFile = $directory.'/queue-rehearsal.json';

if ($action === 'publish') {
    if (is_file($stateFile) || DB::table('jobs')->count() !== 0) {
        throw new RuntimeException('Use an empty clone queue for this rehearsal.');
    }
    [$admin, $association, $success, $failure] = DB::transaction(function (): array {
        $admin = User::factory()->create(['role' => AccountRole::Admin]);
        $officer = User::factory()->create(['role' => AccountRole::FieldOfficer]);
        $association = new Association;
        $association->forceFill([
            'name' => 'Coastal Fisherfolk Association', 'acronym' => 'CFA',
            'barangay_id' => 904, 'coverage_from' => now()->toDateString(), 'created_by' => $admin->id,
        ])->save();
        DB::table('field_assignments')->insert([
            'id' => (string) Str::uuid7(), 'association_id' => $association->id,
            'field_officer_id' => $officer->id, 'capacity_slot' => 1, 'starts_on' => now()->toDateString(),
        ]);
        $activations = [];
        foreach (['Success', 'Failure'] as $lastName) {
            $activation = [
                'membership_id' => (string) Str::uuid7(), 'request_id' => (string) Str::uuid(),
                'code_hash' => hash('sha256', Str::random(32)),
            ];
            DB::table('memberships')->insert([
                'id' => $activation['membership_id'], 'association_id' => $association->id,
                'first_name' => 'Synthetic', 'last_name' => $lastName, 'joined_on' => now()->toDateString(),
            ]);
            DB::table('membership_activations')->insert($activation + [
                'stage' => 'email', 'sent_at' => now()->format('Y-m-d H:i:sP'),
                'expires_at' => now()->addHour()->format('Y-m-d H:i:sP'),
            ]);
            $activations[] = $activation;
        }

        return [$admin, $association, ...$activations];
    });
    $pdf = __DIR__.'/AssocMap_Cebu_Project_Proposal_Synthetic.pdf';
    $review = app(ApprovalReviews::class)->start($admin, [
        'association_id' => $association->id,
        'approval_pdf' => new UploadedFile($pdf, basename($pdf), 'application/pdf', null, true),
    ]);
    SendAccountMail::deliver('runtime-rehearsal@example.test', 'Rehearsal', 'Synthetic queued email',
        sensitive: true, activation: $success);
    SendAccountMail::deliver('runtime-rehearsal@example.test', 'Rehearsal', 'Synthetic queued email',
        sensitive: true, activation: $failure);
    if ($review['status'] !== 'processing' || DB::table('jobs')->count() !== 3) {
        throw new RuntimeException('Web publisher did not queue the three jobs.');
    }
    Cache::put('phase6d5a-web-only', 'synthetic', 300);
    file_put_contents($stateFile, json_encode([
        $admin->id, $review['id'], $success['membership_id'], $failure['membership_id'],
    ], JSON_THROW_ON_ERROR));
    echo "Web published three jobs and cached private review state.\n";

    return;
}

if ($action === 'work') {
    if (Cache::get('phase6d5a-web-only') !== null || DB::table('jobs')->count() !== 3) {
        throw new RuntimeException('Worker cache or queue scope differed from the rehearsal profile.');
    }
    $jar = config('project-workflow.approval_extraction.jar');
    if (! is_string($jar) || ! is_file($jar)) {
        throw new RuntimeException('Local PDF converter JAR is required for this rehearsal.');
    }
    for ($processed = 0; $processed < 5; $processed++) {
        if ($processed === 2) {
            // Sensitive mail rejects this transport before sending, exercising queue retry and failure handling.
            config(['mail.default' => 'rehearsal-refused', 'mail.mailers.rehearsal-refused' => ['transport' => 'log']]);
        }
        $exit = Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'default', '--once' => true, '--timeout' => 60]);
        if ($exit !== 0) {
            throw new RuntimeException('Queue worker exited unsuccessfully.');
        }
    }
    if (DB::table('jobs')->count() !== 0 || count(Mail::mailer('array')->getSymfonyTransport()->messages()) !== 1) {
        throw new RuntimeException('Expected an empty queue and one local array-mail message.');
    }
    echo "Worker processed the PDF, captured one array-mail message and exhausted the forced mail failure.\n";

    return;
}

[$adminId, $reviewId, $successId, $failureId] = json_decode(file_get_contents($stateFile), true, flags: JSON_THROW_ON_ERROR);
$review = app(ApprovalReviews::class)->show(User::findOrFail($adminId), $reviewId);
if ($review['status'] !== 'ready' || $review['associations'] === [] || DB::table('jobs')->count() !== 0
    || DB::table('membership_activations')->where('membership_id', $successId)->value('delivery_failed_at') !== null
    || DB::table('membership_activations')->where('membership_id', $failureId)->value('delivery_failed_at') === null) {
    throw new RuntimeException('Web could not read the completed PDF result or activation state.');
}
echo "Web read a ready PDF result and both activation delivery states.\n";
