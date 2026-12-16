<?php

// Checks public policy pages behavior.

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\AssociationTestCase;

class PublicPolicyPagesTest extends AssociationTestCase
{
    public function test_public_pages_display_their_matching_policy_and_footer_links(): void
    {
        $this->get(route('public.privacy'))
            ->assertOk()
            ->assertSee('Privacy Notice')
            ->assertSee('Pahibalo sa Pagkapribado')
            ->assertSee('Your selected ID image is included with the application')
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
        $association = $this->existingAssociation(1);
        $association->forceFill(['membership_applications_open' => true])->save();
        $municipality = DB::table('barangays')->where('id', $this->barangayId)->value('municipality_id');
        DB::table('municipalities')->where('id', $municipality)->update(['is_active' => true]);
        $this->post(route('public.application.start', [$municipality, $association]))->assertRedirect(route('public.application.form'));
        $this->get(route('public.application.form'))
            ->assertOk()
            ->assertSee('application-privacy-dialog', false)
            ->assertSee('Pahibalo sa Pagkapribado');
    }
}
