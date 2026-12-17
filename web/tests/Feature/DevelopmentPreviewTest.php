<?php

// Checks local-only preview access and simulated administrator actions.

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DevelopmentPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_preview_allows_admin_page_without_password_and_simulates_changes(): void
    {
        config(['app.env' => 'local']);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'localhost']);
        foreach (['/login', '/account/sign-in'] as $login) {
            $this->get($login)->assertOk()->assertSee('data-staff-login', false)
                ->assertSee('data-admin-url="'.route('admin').'"', false);
        }
        $this->withSession(['development_preview' => true])->get('/admin')->assertOk()->assertSee('Admin overview');
        $this->get('/admin/associations')->assertRedirect('/login');
        $missing = (string) Str::uuid7();
        $this->get("/admin/associations/$missing/registration-reference/attachment")->assertRedirect('/login');
        $this->withSession(['development_preview' => true])->post('/admin/associations')
            ->assertRedirect('/admin')->assertSessionHas('status', 'Test action completed. No changes were saved.');
        $this->assertSame(0, DB::table('associations')->count());
    }

    public function test_preview_cannot_be_enabled_or_used_in_production_or_from_a_remote_client(): void
    {
        config(['app.env' => 'production']);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'localhost']);
        $this->postJson('/_development/testing', ['enabled' => true])->assertNotFound();
        $this->withSession(['development_preview' => true])->get('/admin')->assertRedirect('/login');

        config(['app.env' => 'local']);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10', 'HTTP_HOST' => 'localhost']);
        $this->postJson('/_development/testing', ['enabled' => true])->assertNotFound();
    }

    public function test_local_preview_uses_a_sample_association_and_blocks_real_submissions(): void
    {
        config(['app.env' => 'local']);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'localhost']);
        $this->withSession(['development_preview' => true])->get('/application/preview')
            ->assertOk()->assertSee('TEST Association (simulated)');
        $this->withSession(['development_preview' => true])->postJson('/application', [])->assertForbidden();
        $this->withSession(['development_preview' => true])->postJson('/track-application', [])->assertForbidden();
        $this->assertDatabaseCount('membership_applications', 0);
    }

    public function test_a_preview_session_cannot_bypass_checks_from_a_remote_client(): void
    {
        config(['app.env' => 'local']);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10', 'HTTP_HOST' => 'localhost']);
        $this->withSession(['development_preview' => true])->get('/application/preview')->assertNotFound();
        $this->withSession(['development_preview' => true])->postJson('/application', [])->assertUnprocessable();
    }
}
