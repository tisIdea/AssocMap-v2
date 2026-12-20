<?php

use App\Models\Project;
use App\Models\ProjectInput;
use App\Models\ProjectUnit;
use App\Models\User;
use App\Services\Project\DomainRuleException;
use App\Services\Project\Stocking;
use Illuminate\Support\Facades\DB;
use Tests\ProjectPhase2A\ProjectPhase2ATest;

require dirname(__DIR__, 2).'/vendor/autoload.php';

if (PHP_SAPI !== 'cli' || getenv('ASSOCMAP_COMMIT_STOCK_RACE_FIXTURES') !== '1' || $argc !== 6) {
    exit(2);
}

try {
    [, $actorId, $projectId, $inputId, $unitId, $date] = $argv;
    (new ProjectPhase2ATest('test_simultaneous_stocking_cannot_overdraw_shared_balance'))->createApplication();
    DB::statement("SET lock_timeout = '20s'");
    $actor = User::findOrFail($actorId);
    $project = Project::findOrFail($projectId);
    $input = ProjectInput::findOrFail($inputId);
    $unit = ProjectUnit::findOrFail($unitId);
    fwrite(STDOUT, DB::selectOne('select pg_backend_pid() as pid')->pid.PHP_EOL);
    app(Stocking::class)->record($actor, $project, $unit, $input, $date, 70, 'Synthetic race contender');
    fwrite(STDOUT, "allocated\n");
    exit(1);
} catch (DomainRuleException $exception) {
    if ($exception->getMessage() === 'Insufficient received stock on the allocation date.') {
        fwrite(STDOUT, "insufficient balance\n");
        exit(0);
    }
} catch (Throwable) {
    // Avoid printing connection settings or SQL from failed test setup.
}

fwrite(STDERR, "Stocking worker failed unexpectedly.\n");
exit(2);
