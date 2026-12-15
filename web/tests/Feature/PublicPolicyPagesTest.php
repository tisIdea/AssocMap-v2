<?php

// Checks public policy pages behavior.

namespace Tests\Feature;

use Tests\TestCase;

class PublicPolicyPagesTest extends TestCase
{
    public function test_public_pages_display_their_matching_policy_and_footer_links(): void
    {
        $this->get(route('public.privacy'))
            ->assertOk()
            ->assertSee('Privacy Notice')
            ->assertSee('Pahibalo sa Pagkapribado')
            ->assertSee('The ID image is not included in the application submission.')
            ->assertDontSee('OCR and identity verification are not connected to the application.')
            ->assertSee(route('public.terms'));

        $this->get(route('public.terms'))
            ->assertOk()
            ->assertSee('Terms of Use')
            ->assertSee('Mga Kondisyon sa Paggamit')
            ->assertSee(route('public.privacy'));
    }

    public function test_application_keeps_its_privacy_dialog(): void
    {
        $this->get(route('public.application'))
            ->assertOk()
            ->assertSee('application-privacy-dialog', false)
            ->assertSee('Pahibalo sa Pagkapribado');
    }
}
