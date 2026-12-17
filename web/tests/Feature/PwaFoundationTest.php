<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_sign_in_and_staff_pages_share_the_install_metadata(): void
    {
        foreach (['/', '/login', '/account/sign-in', '/application', '/privacy-notice', '/terms-of-use'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee('rel="manifest"', false)
                ->assertSee('manifest.webmanifest', false)
                ->assertSee('data-service-worker-url=', false);
        }

        $admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->actingAs($admin, 'web')->get('/admin')->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee('data-service-worker-url=', false);
    }

    public function test_application_guidance_and_policy_links_are_available(): void
    {
        $this->get('/application')->assertOk()->assertSee('Select your municipality')->assertSee(route('public.application.tracking'));
        foreach (['/', '/application', '/privacy-notice', '/terms-of-use'] as $path) {
            $this->get($path)->assertOk()->assertSee(route('public.privacy'))->assertSee(route('public.terms'));
        }
    }

    public function test_manifest_icons_have_the_sizes_advertised_to_installing_browsers(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('./', $manifest['start_url']);
        $this->assertSame('./', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);

        foreach ($manifest['icons'] as $icon) {
            $this->assertStringStartsWith('pwa-icons/', $icon['src']);
            [$width, $height] = getimagesize(public_path(ltrim($icon['src'], '/')));
            $this->assertSame($icon['sizes'], "{$width}x{$height}");
        }
    }
}
