<?php

// Checks application mode behavior.

namespace Tests\Feature;

use Tests\TestCase;

class ApplicationTestModeTest extends TestCase
{
    public function test_test_controls_are_available_only_in_local_environment(): void
    {
        config(['app.env' => 'local']);
        $this->get(route('public.application'))->assertOk()
            ->assertSee('data-development-test-mode', false)
            ->assertSee('data-preview-submit', false)
            ->assertSee('test-receipt-dialog', false);

        $this->get(route('home'))->assertOk()->assertSee('data-development-test-mode', false);
        $this->get(route('public.privacy'))->assertOk()->assertSee('data-development-test-mode', false);
        $this->get(route('login'))->assertOk()->assertSee('data-development-test-mode', false);
        $this->assertStringContainsString('data-development-test-mode', view('layouts.app')->render());

        config(['app.env' => 'production']);
        $this->get(route('public.application'))->assertOk()
            ->assertDontSee('data-development-test-mode', false)
            ->assertDontSee('data-preview-submit', false)
            ->assertDontSee('test-receipt-dialog', false);
        $this->get(route('home'))->assertOk()->assertDontSee('data-development-test-mode', false);
        $this->get(route('public.privacy'))->assertOk()->assertDontSee('data-development-test-mode', false);
        $this->get(route('login'))->assertOk()->assertDontSee('data-development-test-mode', false);
        $this->assertStringNotContainsString('data-development-test-mode', view('layouts.app')->render());
    }
}
