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
            ->assertSee('data-test-mode', false)
            ->assertSee('data-preview-submit', false)
            ->assertSee('test-receipt-dialog', false);

        $this->get(route('home'))->assertOk()->assertSee('data-test-mode', false);
        $this->get(route('public.privacy'))->assertOk()->assertSee('data-test-mode', false);

        config(['app.env' => 'production']);
        $this->get(route('public.application'))->assertOk()
            ->assertDontSee('data-test-mode', false)
            ->assertDontSee('data-preview-submit', false)
            ->assertDontSee('test-receipt-dialog', false);
        $this->get(route('home'))->assertOk()->assertDontSee('data-test-mode', false);
        $this->get(route('public.privacy'))->assertOk()->assertDontSee('data-test-mode', false);
    }
}
