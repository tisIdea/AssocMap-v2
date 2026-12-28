<?php

// Dedicated loopback router for the synthetic reporting workspace.
// Run with: php -S 127.0.0.1:8787 -t public scripts/reporting-preview-server.php

use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;

$root = dirname(__DIR__);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if (! in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    || isset($_SERVER['HTTP_X_FORWARDED_FOR'])
    || ! in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
    http_response_code(403);
    exit('Local read-only reporting preview.');
}

if (is_string($path) && str_starts_with($path, '/build/')) {
    $asset = realpath($root.'/public'.$path);
    $build = realpath($root.'/public/build');
    if ($asset && $build && str_starts_with($asset, $build.DIRECTORY_SEPARATOR) && is_file($asset)) {
        return false;
    }
}

// The report heading uses the same public brand image as the exports.
if ($path === '/images/brand/assocmap-logo-256.png' && is_file($root.'/public'.$path)) {
    return false;
}

if ($path === '/') {
    header('Location: /reporting-preview', true, 302);
    exit;
}

if ($path !== '/reporting-preview') {
    http_response_code(404);
    exit('Only the synthetic reporting workspace is available on this server.');
}

$database = $root.'/storage/app/private/reporting-preview-decimal-v2.sqlite';
$cache = $root.'/bootstrap/cache/reporting-preview-config.php';
$routes = $root.'/bootstrap/cache/reporting-preview-routes.php';
if (file_exists($root.'/bootstrap/cache/config.php') || file_exists($cache) || file_exists($routes)) {
    http_response_code(503);
    exit('Cached Laravel configuration or preview routes detected. Resolve the cache before starting this preview.');
}
if (! is_file($database) || is_link($database)) {
    http_response_code(503);
    exit('Run php scripts/seed-reporting-preview.php from web first.');
}

// Override inherited environment and dotenv values before Laravel boots.
$environment = [
    'APP_ENV' => 'local', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:8787',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'APP_CONFIG_CACHE' => $cache, 'APP_ROUTES_CACHE' => $routes,
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database, 'DB_URL' => '',
    'SESSION_DRIVER' => 'array', 'SESSION_COOKIE' => 'assocmap_reporting_preview',
    'SESSION_SECURE_COOKIE' => 'false', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync',
    'MAIL_MAILER' => 'array', 'APP_MAINTENANCE_DRIVER' => 'file',
];
foreach ($environment as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $_SERVER[$key] = $value;
}

define('REPORTING_PREVIEW_SERVER', true);
define('LARAVEL_START', microtime(true));
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->afterBootstrapping(LoadConfiguration::class, function ($app) use ($database): void {
    $config = $app['config'];
    if ($app->configurationIsCached() || $config->get('database.default') !== 'sqlite'
        || $config->get('database.connections.sqlite.database') !== $database
        || $config->get('database.connections.sqlite.url')
        || $config->get('session.driver') !== 'array' || $config->get('cache.default') !== 'array') {
        throw new RuntimeException('Unsafe reporting preview configuration.');
    }

    // Remove every alternate database connection before middleware or providers run.
    $config->set('database.connections', ['sqlite' => $config->get('database.connections.sqlite')]);
});
$app->handleRequest(Request::capture());
