<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class WorkspaceLoginValidationTest extends TestCase
{
    public function test_both_login_addresses_share_the_generic_response_and_normalized_throttle(): void
    {
        Log::spy();
        $payload = ['email' => ' user@example.test ', 'password' => ['invalid']];
        $response = ['message' => 'Invalid email or password'];

        foreach (['/login', '/account/sign-in', '/login', '/account/sign-in', '/login'] as $route) {
            $this->postJson($route, $payload)->assertUnprocessable()->assertExactJson($response);
        }

        $this->postJson('/account/sign-in', ['email' => 'USER@EXAMPLE.TEST'] + $payload)
            ->assertStatus(429)->assertExactJson($response)->assertHeader('Retry-After');
        $this->postJson('/login', ['email' => 'other@example.test'] + $payload)->assertUnprocessable();

        Log::shouldHaveReceived('info')->with('Account access login_failed', ['user_id' => null])->times(6);
        Log::shouldHaveReceived('info')->with('Account access login_failed', ['user_id' => null, 'reason' => 'throttled'])->once();
    }
}
