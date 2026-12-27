<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Laravel\Boost\Mcp\Tools\SearchDocs;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\McpServiceProvider;
use Symfony\Component\Console\Input\ArgvInput;

require dirname(__DIR__).'/vendor/autoload.php';

final class AssocMapBoostDocs extends Server
{
    protected string $name = 'AssocMap Laravel documentation';

    protected array $tools = [SearchDocs::class];
}

foreach ([
    'APP_ENV' => 'testing',
    'APP_DEBUG' => 'false',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => ':memory:',
    'DB_URL' => '',
    'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'MAIL_MAILER' => 'array',
] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $_SERVER[$key] = $value;
}

$app = require dirname(__DIR__).'/bootstrap/app.php';
// A unique nonexistent environment file keeps the hosted app settings out of this process.
$app->loadEnvironmentFrom('.env.boost-docs-'.bin2hex(random_bytes(16)));

if ($app->configurationIsCached()) {
    fwrite(STDERR, "Boost documentation requires an uncached Laravel configuration.\n");
    exit(1);
}

$app->make(Kernel::class)->bootstrap();
$app->register(McpServiceProvider::class);
Mcp::local('assocmap-boost-docs', AssocMapBoostDocs::class);

exit($app->handleCommand(new ArgvInput(['boost-docs', 'mcp:start', 'assocmap-boost-docs'])));
