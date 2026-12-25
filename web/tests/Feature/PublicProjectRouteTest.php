<?php

namespace Tests\Feature;

use App\Services\PartialProjectRoute;
use App\Services\ProjectSites;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class PublicProjectRouteTest extends TestCase
{
    private const PATH = '/map/project-sites/9/route';

    private const START = ['longitude' => 123.9494, 'latitude' => 10.3103, 'mode' => 'drive'];

    private const DESTINATION = [123.9521, 10.3135];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.mapbox.directions_token' => 'pk.stub']);
        Http::preventStrayRequests();
    }

    public function test_returns_route_from_provider_to_published_coordinates(): void
    {
        $this->mock(ProjectSites::class)->shouldReceive('publicCoordinates')->with(9)->once()->andReturn(self::DESTINATION);
        Http::fake(['api.mapbox.com/*' => Http::response($this->providerRoute())]);

        $this->postJson(self::PATH, self::START + ['destination' => [0, 0]])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('geometry.coordinates.1', self::DESTINATION)
            ->assertJsonPath('distance', 1500)
            ->assertJsonPath('duration', 420)
            ->assertJsonPath('steps.0.instruction', 'Continue on the main road');

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/mapbox/driving/123.9494,10.3103;123.9521,10.3135')
            && $request['exclude'] === 'ferry' && $request['radiuses'] === '50;50' && $request['steps'] === 'true');
    }

    public function test_invalid_start_is_rejected_before_routing(): void
    {
        $this->postJson(self::PATH, ['longitude' => 181, 'latitude' => -91, 'mode' => 'boat'])
            ->assertUnprocessable()->assertJsonValidationErrors(['longitude', 'latitude', 'mode']);
        Http::assertNothingSent();
    }

    public function test_unpublished_destination_is_rejected_before_routing(): void
    {
        $this->mock(ProjectSites::class)->shouldReceive('publicCoordinates')->with(9)->once()
            ->andThrow(new NotFoundHttpException);

        $this->postJson(self::PATH, self::START)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_reports_offshore_unavailability_and_rejects_ferry_or_distant_snap(): void
    {
        $this->mock(PartialProjectRoute::class)->shouldReceive('route')->times(4)->andReturnNull();
        $this->mock(ProjectSites::class)->shouldReceive('publicCoordinates')->with(9)->andReturn(self::DESTINATION);
        Http::fake(['api.mapbox.com/*' => Http::sequence()
            ->push(['code' => 'NoRoute'])
            ->push(['code' => 'NoSegment'])
            ->push($this->providerRoute('ferry'))
            ->push($this->providerRoute('driving', [124.026, 10.246]))]);

        for ($index = 0; $index < 4; $index++) {
            $this->postJson(self::PATH, self::START)->assertUnprocessable()->assertExactJson(['code' => 'no_route']);
        }
    }

    public function test_uses_walking_profile_and_handles_provider_failure_without_details(): void
    {
        $this->mock(ProjectSites::class)->shouldReceive('publicCoordinates')->with(9)->andReturn(self::DESTINATION);
        Http::fake(['api.mapbox.com/*' => Http::sequence()
            ->push($this->providerRoute('walking'))
            ->push(['message' => 'Private upstream error'], 403)]);

        $walk = array_replace(self::START, ['mode' => 'walk']);
        $this->postJson(self::PATH, $walk)->assertOk();
        $this->postJson(self::PATH, $walk)->assertServiceUnavailable()->assertDontSee('Private upstream error');
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/mapbox/walking/'));
    }

    public function test_connection_failure_does_not_expose_token_or_coordinates(): void
    {
        $this->mock(ProjectSites::class)->shouldReceive('publicCoordinates')->with(9)->andReturn(self::DESTINATION);
        Http::fake(['api.mapbox.com/*' => Http::failedConnection('pk.stub 123.9494')]);

        $this->postJson(self::PATH, self::START)->assertServiceUnavailable()->assertDontSee('pk.stub')->assertDontSee('123.9494');
    }

    public function test_limits_public_route_requests(): void
    {
        $this->mock(PartialProjectRoute::class)->shouldReceive('route')->times(10)->andReturnNull();
        $this->mock(ProjectSites::class)->shouldReceive('publicCoordinates')->with(9)->times(10)->andReturn(self::DESTINATION);
        Http::fake(['api.mapbox.com/*' => Http::response(['code' => 'NoRoute'])]);

        for ($index = 0; $index < 10; $index++) {
            $this->postJson(self::PATH, self::START)->assertUnprocessable();
        }
        $this->postJson(self::PATH, self::START)->assertTooManyRequests();
        Http::assertSentCount(10);
    }

    public function test_partial_route_preserves_site_and_rejects_ferry_and_missing_mode(): void
    {
        $terminal = [123.9478898, 10.313371];
        $this->mock(ProjectSites::class)->shouldReceive('publicCoordinates')->with(9)->times(5)->andReturn(self::DESTINATION);
        $missingIntersections = $this->providerRoute('driving', $terminal);
        unset($missingIntersections['routes'][0]['legs'][0]['steps'][0]['intersections']);
        $ferryClass = $this->providerRoute('driving', $terminal);
        $ferryClass['routes'][0]['legs'][0]['steps'][0]['intersections'][0]['classes'] = ['ferry'];
        Http::fake(['api.mapbox.com/*' => Http::sequence()
            ->push(['code' => 'NoSegment'])->push($this->providerRoute('driving', $terminal))
            ->push(['code' => 'NoSegment'])->push($this->providerRoute('ferry', $terminal))
            ->push(['code' => 'NoSegment'])->push($this->providerRoute('', $terminal))
            ->push(['code' => 'NoSegment'])->push($missingIntersections)
            ->push(['code' => 'NoSegment'])->push($ferryClass)]);

        $this->postJson(self::PATH, self::START)->assertOk()
            ->assertJsonPath('partial.site', self::DESTINATION)
            ->assertJsonPath('partial.name', 'Cebu-Mactan Ferry Passenger Terminal Building')
            ->assertJsonPath('geometry.coordinates.1', $terminal);
        $this->postJson(self::PATH, self::START)->assertUnprocessable()->assertExactJson(['code' => 'no_route']);
        $this->postJson(self::PATH, self::START)->assertUnprocessable()->assertExactJson(['code' => 'no_route']);
        $this->postJson(self::PATH, self::START)->assertUnprocessable()->assertExactJson(['code' => 'no_route']);
        $this->postJson(self::PATH, self::START)->assertUnprocessable()->assertExactJson(['code' => 'no_route']);
        Http::assertSentCount(10);
    }

    public function test_missing_eligible_candidates_leave_synthetic_sites_unavailable(): void
    {
        $this->assertSame('sqlite', DB::getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::statement('CREATE TABLE pilot_sites (id INTEGER PRIMARY KEY, longitude REAL, latitude REAL)');
        DB::table('pilot_sites')->insert([
            ['id' => 9, 'longitude' => 124.026, 'latitude' => 10.246],
            ['id' => 10, 'longitude' => 123.390, 'latitude' => 9.997],
            ['id' => 11, 'longitude' => 123.893, 'latitude' => 10.310],
            ['id' => 12, 'longitude' => 123.796, 'latitude' => 10.244],
        ]);
        $this->mock(ProjectSites::class)->shouldReceive('publicCoordinates')->times(4)->andReturnUsing(function (int $id) {
            $site = DB::table('pilot_sites')->find($id);

            return [$site->longitude, $site->latitude];
        });
        Http::fake(['api.mapbox.com/*' => Http::response(['code' => 'NoSegment'])]);

        foreach (range(9, 12) as $id) {
            $this->postJson("/map/project-sites/{$id}/route", self::START)
                ->assertUnprocessable()->assertExactJson(['code' => 'no_route']);
        }
        Http::assertSentCount(4);
    }

    private function providerRoute(string $mode = 'driving', array $end = self::DESTINATION): array
    {
        return ['code' => 'Ok', 'routes' => [[
            'geometry' => ['type' => 'LineString', 'coordinates' => [[123.9494, 10.3103], $end]],
            'distance' => 1500,
            'duration' => 420,
            'legs' => [['steps' => [[
                'mode' => $mode,
                'intersections' => [['classes' => []]],
                'distance' => 1500,
                'maneuver' => ['instruction' => 'Continue on the main road'],
            ]]]],
        ]]];
    }
}
