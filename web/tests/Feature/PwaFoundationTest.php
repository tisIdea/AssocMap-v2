<?php

// Checks pwa foundation behavior.

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_guidance_explains_each_stage_and_submission_starts_safely(): void
    {
        $this->get('/application')->assertOk()
            ->assertSee('Before applying')
            ->assertSee('During the application')
            ->assertSee('After applying')
            ->assertSee('Loading submission options')
            ->assertSee('data-normal-submit', false)
            ->assertSee(route('public.application.store'));
    }

    public function test_public_sign_in_and_staff_pages_share_the_install_metadata(): void
    {
        foreach (['/', '/login', '/application', '/privacy-notice', '/terms-of-use'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee('rel="manifest"', false)
                ->assertSee('manifest.webmanifest', false)
                ->assertSee('js/pwa-register.js', false);
        }

        $admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->actingAs($admin, 'web')->get('/admin')->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee('js/pwa-register.js', false);
    }

    public function test_offline_notice_loads_the_shared_update_notifier(): void
    {
        $html = file_get_contents(public_path('offline.html'));
        $this->assertStringContainsString('js/pwa-register.js', $html);
        $this->assertStringContainsString('css/pwa-ui.css', $html);
    }

    public function test_policy_pages_are_reachable_from_public_footer(): void
    {
        foreach (['/', '/application', '/privacy-notice', '/terms-of-use'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee(route('public.privacy'))
                ->assertSee(route('public.terms'));
        }
    }

    public function test_manifest_icons_have_the_sizes_advertised_to_installing_browsers(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('/', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);

        foreach ($manifest['icons'] as $icon) {
            [$width, $height] = getimagesize(public_path(ltrim($icon['src'], '/')));
            $this->assertSame($icon['sizes'], "{$width}x{$height}");
        }
    }
}
