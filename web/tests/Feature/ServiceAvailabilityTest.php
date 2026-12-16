<?php

// Checks connection-status responses and service-failure handling.

namespace Tests\Feature;

use App\Exceptions\ServiceFailureResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PDO;
use PDOException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ServiceAvailabilityTest extends TestCase
{
    public function test_error_details_are_available_only_for_local_debug_requests(): void
    {
        $this->app['config']->set('app.env', 'local');
        $this->app['config']->set('app.debug', true);
        $error = new RuntimeException('Diagnostic <detail>');
        $local = Request::create('http://localhost/broken', 'GET', server: ['REMOTE_ADDR' => '127.0.0.1']);
        $response = ServiceFailureResponse::render($error, $local);
        $this->assertStringContainsString('Developer error details', $response->getContent());
        $this->assertStringContainsString('<base href="/">', $response->getContent());
        $this->assertStringContainsString('Stack trace', $response->getContent());
        $this->assertStringContainsString('Diagnostic &lt;detail&gt;', $response->getContent());
        $this->assertStringNotContainsString('Diagnostic <detail>', $response->getContent());

        $remote = Request::create('http://localhost/broken', 'GET', server: ['REMOTE_ADDR' => '192.0.2.1']);
        $this->assertStringNotContainsString('Diagnostic', ServiceFailureResponse::render($error, $remote)->getContent());
        $local->headers->set('X-Forwarded-For', '192.0.2.1');
        $this->assertStringNotContainsString('Diagnostic', ServiceFailureResponse::render($error, $local)->getContent());
        $local->headers->remove('X-Forwarded-For');
        $this->app['config']->set('app.debug', false);
        $this->assertStringNotContainsString('Diagnostic', ServiceFailureResponse::render($error, $local)->getContent());
    }

    public function test_postgresql_has_a_bounded_connection_timeout(): void
    {
        if (! extension_loaded('pdo_pgsql')) {
            $this->markTestSkipped('PDO PostgreSQL is not installed.');
        }

        // The test guard removes hosted connections from runtime configuration.
        $database = require config_path('database.php');
        $this->assertGreaterThanOrEqual(2, $database['connections']['pgsql']['options'][PDO::ATTR_TIMEOUT]);
    }

    public function test_connection_check_succeeds_without_a_session(): void
    {
        DB::shouldReceive('select')->once()->with('select 1')->andReturn([]);

        $this->get('/connection-status')->assertOk()->assertJson(['available' => true])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_connection_check_returns_generic_unavailable_response(): void
    {
        DB::shouldReceive('select')->once()->andThrow(new RuntimeException('private database detail'));

        $this->get('/connection-status')->assertStatus(503)->assertJson(['available' => false])
            ->assertDontSee('private database detail');
    }

    public function test_database_connection_failure_renders_safe_503_before_session_is_available(): void
    {
        $error = new PDOException('SQLSTATE[08006] [7] secret host');
        $response = ServiceFailureResponse::render($error, Request::create('/admin', 'GET'));

        $this->assertSame(503, $response->getStatusCode());
        $this->assertStringContainsString('Service temporarily unavailable', $response->getContent());
        $this->assertStringNotContainsString('secret host', $response->getContent());
    }

    public function test_other_server_errors_have_a_generic_message_and_keep_500_status(): void
    {
        $error = new PDOException('SQLSTATE[23505] duplicate key');

        $response = ServiceFailureResponse::render($error, Request::create('/admin', 'GET'));
        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('data-failure-type="server"', $response->getContent());
        $this->assertStringNotContainsString('duplicate key', $response->getContent());
    }

    public function test_client_errors_keep_their_normal_handling(): void
    {
        $request = Request::create('/missing', 'GET');
        $this->assertNull(ServiceFailureResponse::render(new NotFoundHttpException, $request));
        $this->assertNull(ServiceFailureResponse::render(new HttpException(419), $request));
    }

    public function test_unexpected_http_failure_uses_the_shared_safe_page(): void
    {
        Route::get('/synthetic-failure', function () {
            throw new RuntimeException('private test error');
        });

        $this->get('/synthetic-failure')->assertStatus(500)
            ->assertSee('data-failure-type="server"', false)
            ->assertDontSee('private test error');
    }

    public function test_connection_failure_returns_safe_json_for_api_requests(): void
    {
        $request = Request::create('/api/test', 'POST', server: ['HTTP_ACCEPT' => 'application/json']);
        $response = ServiceFailureResponse::render(new PDOException('SQLSTATE[08006] secret'), $request);

        $this->assertSame(503, $response->getStatusCode());
        $this->assertStringNotContainsString('secret', $response->getContent());
    }
}
