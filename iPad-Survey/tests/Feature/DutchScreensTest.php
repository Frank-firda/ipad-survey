<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DutchScreensTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_and_password_screens_are_dutch(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Profielgegevens')
            ->assertSee('Wachtwoord wijzigen')
            ->assertSee('Account verwijderen')
            ->assertSee('De laatste beheerder kan het account niet verwijderen.')
            ->assertSee('Opslaan')
            ->assertDontSee('Profile Information')
            ->assertDontSee('Update Password')
            ->assertDontSee('Delete Account');

        $this->post('/logout');

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Wachtwoord vergeten? Geen probleem.')
            ->assertSee('Stuur herstellink')
            ->assertDontSee('Email Password Reset Link');
    }

    public function test_password_reset_validation_errors_are_dutch(): void
    {
        $this->from(route('password.request'))
            ->followingRedirects()
            ->post(route('password.email'), [])
            ->assertOk()
            ->assertSee('Vul een e-mailadres in.')
            ->assertDontSee('The email field is required.');
    }

    public function test_response_filter_errors_are_shown_in_dutch(): void
    {
        $this->actingAs(User::factory()->create())
            ->from(route('responses.index'))
            ->followingRedirects()
            ->get(route('responses.index', [
                'from' => 'geen-datum',
            ]))
            ->assertOk()
            ->assertSee('Vul een geldige begindatum en tijd in.');
    }

    public function test_missing_page_uses_a_dutch_error_screen(): void
    {
        $this->get('/deze-pagina-bestaat-niet')
            ->assertNotFound()
            ->assertSee('Pagina niet gevonden')
            ->assertSee('Deze pagina bestaat niet of is verplaatst.')
            ->assertDontSee('Not Found');
    }

    public function test_admin_navigation_uses_dutch_labels(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('ipad-instances.index'))
            ->assertOk()
            ->assertSee('Overzicht')
            ->assertSee('Beheerder')
            ->assertDontSee('Administrator');
    }
}
