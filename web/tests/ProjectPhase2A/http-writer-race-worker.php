<?php

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\ProjectPhase2A\ProjectHttpWriterRace;
use Tests\ProjectPhase2A\ProjectPhase2ATest;

require dirname(__DIR__, 2).'/vendor/autoload.php';

if (PHP_SAPI !== 'cli' || getenv('ASSOCMAP_PHASE4B2_COMMIT_CLONE') !== '1') {
    exit(2);
}

$stage = 'worker-input';
try {
    $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $stage = 'worker-bootstrap';
    (new ProjectPhase2ATest('test_independent_http_writer_race'))->createApplication();
    config(['app.debug' => false, 'logging.default' => 'null']);
    Mail::fake();
    Notification::fake();
    $stage = 'worker-timeouts';
    DB::statement("SET lock_timeout = '25s'");
    DB::statement("SET statement_timeout = '28s'");
    $stage = 'worker-fixture';
    $project = Project::findOrFail($input['project_id']);
    if (! str_starts_with($project->project_name, 'phase4b2-'.ProjectHttpWriterRace::runId().'-')
        || ! preg_match('#\A/projects/'.preg_quote($project->id, '#').'/(sites|production|finance)(/|\z)#', $input['path'])) {
        throw new RuntimeException('Request does not address the synthetic race project.');
    }
    $actor = User::findOrFail($input['actor_id']);
    fwrite(STDOUT, 'pid='.DB::selectOne('select pg_backend_pid() as pid')->pid.PHP_EOL);
    fflush(STDOUT);
    $stage = 'worker-dispatch';
    $response = ProjectHttpWriterRace::post($actor, $input['path'], $input['payload']);
    $stage = 'worker-response';
    $body = json_decode($response->getContent(), true);
    // Emit the assertion fields only. Do not print HTTP headers, cookies or exception details.
    fwrite(STDOUT, json_encode([
        'status' => $response->getStatusCode(),
        'id' => $response->getStatusCode() === 201 ? ($body['id'] ?? null) : null,
        'fields' => array_keys($body['errors'] ?? []),
    ], JSON_THROW_ON_ERROR).PHP_EOL);
    exit(0);
} catch (Throwable $error) {
    fwrite(STDERR, ProjectHttpWriterRace::diagnostic($stage, $error));
    exit(2);
}
