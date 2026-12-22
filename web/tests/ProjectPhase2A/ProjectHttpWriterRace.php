<?php

namespace Tests\ProjectPhase2A;

use App\Models\AssociationPosition;
use App\Models\OfficerTerm;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\AssertionFailedError;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

final class ProjectHttpWriterRace
{
    public static function diagnostic(string $stage, Throwable $error): string
    {
        $class = match (true) {
            $error instanceof AssertionFailedError => 'AssertionFailedError',
            $error instanceof QueryException => 'QueryException',
            $error instanceof ProcessTimedOutException => 'ProcessTimedOutException',
            $error instanceof \PDOException => 'PDOException',
            $error instanceof \JsonException => 'JsonException',
            $error::class === RuntimeException::class => 'RuntimeException',
            $error instanceof \TypeError => 'TypeError',
            default => 'Throwable',
        };
        $detail = match (true) {
            preg_match('/\AUnsafe test setting: (PGOPTIONS|DB_URL|PGHOSTADDR|PGSERVICE|PGSERVICEFILE|PGSYSCONFDIR)\. Use the isolated PHPUnit configuration\.\z/', $error->getMessage(), $match) === 1 => $match[1],
            $error instanceof ProcessTimedOutException => 'process-timeout',
            $error instanceof \PDOException && (string) $error->getCode() === '55P03' => 'lock-timeout',
            $error instanceof \PDOException && (string) $error->getCode() === '57014' => 'statement-cancelled',
            $error instanceof \PDOException && str_starts_with((string) $error->getCode(), '23') => 'integrity-constraint',
            $error->getMessage() === 'Timed out waiting for PostgreSQL to report both HTTP writers blocked.' => 'contention-timeout',
            $error->getMessage() === 'An HTTP worker exited before contention was observed.' => 'worker-exited',
            $error->getMessage() === 'The HTTP worker did not return a complete response.' => 'worker-response',
            default => 'details-withheld',
        };

        return "phase4b2-diagnostic|{$stage}|{$class}|{$detail}".PHP_EOL;
    }

    public static function runId(): string
    {
        $runId = getenv('ASSOCMAP_PHASE4B2_RUN_ID');
        if (getenv('ASSOCMAP_PHASE4B2_COMMIT_CLONE') !== '1'
            || ! is_string($runId)
            || ! preg_match('/\A[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\z/', $runId)) {
            throw new RuntimeException('The HTTP races require authorization and a fresh v4 run UUID.');
        }

        return $runId;
    }

    public static function assertIsolatedClone(): void
    {
        $marker = 'assocmap-phase4b2-'.self::runId();
        $configured = getenv('ASSOCMAP_PHASE4B2_CLONE_DIRECTORY');
        $directory = is_string($configured) ? str_replace('\\', '/', $configured) : '';
        self::assertCloneDirectory($directory, $marker);

        $cluster = DB::selectOne("select current_setting('cluster_name') as name, current_setting('data_directory') as directory");
        if ($cluster->name !== $marker || str_replace('\\', '/', $cluster->directory) !== $directory) {
            throw new RuntimeException('The PostgreSQL cluster is not the dedicated race clone for this run.');
        }
    }

    private static function assertCloneDirectory(string $directory, string $marker): void
    {
        if (PHP_OS_FAMILY !== 'Windows' || $directory !== 'C:/AssocMapPg/phase4b2-runs/'.$marker) {
            throw new RuntimeException('The race requires the authorized run-marked Windows clone directory.');
        }

        self::assertCanonicalDirectory($directory);
    }

    private static function assertCanonicalDirectory(string $directory): void
    {
        clearstatcache(true);
        if (! is_dir($directory) || ! is_readable($directory)) {
            throw new RuntimeException('The race clone directory is missing or inaccessible.');
        }

        // Walk every path component because PHP's link checks do not cover all Windows reparse points.
        $check = new Process(
            ['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', <<<'POWERSHELL'
                $ErrorActionPreference = 'Stop'
                $path = $env:ASSOCMAP_PHASE4B2_CLONE_DIRECTORY.Replace('/', '\')
                $item = Get-Item -LiteralPath $path -Force
                if ($item.FullName -cne $path) { exit 1 }
                while ($null -ne $item) {
                    $attributes = $item.Attributes
                    if (!($attributes -band [IO.FileAttributes]::Directory) -or
                        ($attributes -band [IO.FileAttributes]::ReparsePoint)) { exit 1 }
                    $item = $item.Parent
                }
                POWERSHELL],
            env: ['ASSOCMAP_PHASE4B2_CLONE_DIRECTORY' => $directory],
            timeout: 5,
        );
        if ($check->run() !== 0 || str_replace('\\', '/', realpath($directory) ?: '') !== $directory) {
            throw new RuntimeException('The race clone directory must be canonical and contain no reparse points.');
        }
    }

    public static function post(User $actor, string $path, array $payload): Response
    {
        $app = app();
        $guard = $app['auth']->guard('web');
        $guard->forgetUser();
        $session = $app['session.store'];
        $session->start();
        $session->put($guard->getName(), $actor->id);
        $session->regenerateToken();
        $csrf = $session->token();
        $session->save();
        $cookie = $session->getName();
        $encrypter = $app['encrypter'];
        $encrypted = $encrypter->encrypt(CookieValuePrefix::create($cookie, $encrypter->getKey()).$session->getId(), false);
        $request = Request::create($path, 'POST', [], [$cookie => $encrypted], [], [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $csrf,
        ], json_encode($payload, JSON_THROW_ON_ERROR));
        $kernel = $app->make(Kernel::class);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return $response;
    }

    public function run(Project $project, array $first, array $second): array
    {
        self::assertIsolatedClone();
        if (! str_starts_with($project->project_name, 'phase4b2-'.self::runId().'-') || DB::transactionLevel() !== 1) {
            throw new RuntimeException('The race requires a run-owned project and a single fixture transaction.');
        }
        $currentOffices = OfficerTerm::query()->where('association_id', $project->association_id)
            ->whereIn('position', [AssociationPosition::Secretary->value, AssociationPosition::Treasurer->value])
            ->currentOn(now('Asia/Manila')->toDateString())->pluck('position');
        if ($currentOffices->duplicates()->isNotEmpty()) {
            throw new RuntimeException('The race fixture cannot share a current office between multiple holders.');
        }

        $workers = array_map(fn (array $request) => new Process(
            [PHP_BINARY, '-d', 'log_errors=0', '-d', 'display_errors=0', __DIR__.'/http-writer-race-worker.php'],
            base_path(),
            input: json_encode(['project_id' => $project->id] + $request, JSON_THROW_ON_ERROR),
            timeout: 35,
        ), [$first, $second]);
        DB::commit();
        $parentPid = (int) DB::selectOne('select pg_backend_pid() as pid')->pid;

        try {
            DB::beginTransaction();
            DB::table('associations')->where('id', $project->association_id)->lockForUpdate()->sole();
            foreach ($workers as $worker) {
                $worker->start();
            }
            $this->awaitContention($workers, $parentPid);
            DB::commit();

            return array_map($this->result(...), $workers);
        } finally {
            try {
                if (DB::transactionLevel() > 0) {
                    DB::rollBack();
                }
            } finally {
                foreach ($workers as $worker) {
                    $worker->stop(0);
                }
            }
        }
    }

    private function awaitContention(array $workers, int $parentPid): void
    {
        $deadline = hrtime(true) + 12_000_000_000;
        do {
            $pids = [];
            foreach ($workers as $worker) {
                if (! $worker->isRunning()) {
                    $this->forwardWorkerDiagnostic($worker);
                    throw new RuntimeException('An HTTP worker exited before contention was observed.');
                }
                if (preg_match('/\Apid=(\d+)\R/', $worker->getOutput(), $match)) {
                    $pids[] = (int) $match[1];
                }
            }
            if (count($pids) === 2) {
                if (count(array_unique([$parentPid, ...$pids])) !== 3) {
                    throw new RuntimeException('The coordinator and requests must have distinct PostgreSQL backends.');
                }
                $lock = DB::selectOne(
                    'select cast(? as int) = any(pg_blocking_pids(cast(? as int))) as a_parent,
                            cast(? as int) = any(pg_blocking_pids(cast(? as int))) as b_parent,
                            cast(? as int) = any(pg_blocking_pids(cast(? as int))) as a_waits_b,
                            cast(? as int) = any(pg_blocking_pids(cast(? as int))) as b_waits_a',
                    [$parentPid, $pids[0], $parentPid, $pids[1], $pids[1], $pids[0], $pids[0], $pids[1]],
                );
                if (($lock->a_parent && ($lock->b_parent || $lock->b_waits_a)) || ($lock->b_parent && $lock->a_waits_b)) {
                    fwrite(STDOUT, "Observed both HTTP writers blocked on association lock: {$pids[0]}, {$pids[1]} (coordinator {$parentPid}).\n");

                    return;
                }
            }
            usleep(20_000);
        } while (hrtime(true) < $deadline);

        throw new RuntimeException('Timed out waiting for PostgreSQL to report both HTTP writers blocked.');
    }

    private function result(Process $worker): array
    {
        if ($worker->wait() !== 0 || ! preg_match('/\Apid=\d+\R([^\r\n]+)\R?\z/', $worker->getOutput(), $match)) {
            $this->forwardWorkerDiagnostic($worker);
            throw new RuntimeException('The HTTP worker did not return a complete response.');
        }

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    private function forwardWorkerDiagnostic(Process $worker): void
    {
        $diagnostic = $worker->getErrorOutput();
        if (preg_match('/\Aphase4b2-diagnostic\|worker-(input|bootstrap|timeouts|fixture|dispatch|response)\|[A-Za-z]+\|[A-Za-z0-9_-]+\R\z/', $diagnostic)) {
            fwrite(STDOUT, $diagnostic);
        }
    }
}
