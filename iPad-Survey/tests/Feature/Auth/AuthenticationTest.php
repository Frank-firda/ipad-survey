<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('<title>Inloggen · iPad Survey</title>', false);
        $response->assertSee('<form method="POST" action="'.route('login').'" novalidate>', false);
        $response->assertSee('required', false);
        $response->assertSee('E-mailadres');
        $response->assertSee('Wachtwoord');
        $response->assertSee('Onthoud mij');
        $response->assertSee('Wachtwoord vergeten?');
        $response->assertSee('Inloggen');
        $response->assertSee('Beheerportaal');
        $response->assertDontSee('Remember me');
        $response->assertDontSee('Forgot your password?');
        $response->assertDontSee('>Log in<', false);
    }

    public function test_login_validation_and_auth_errors_are_shown_in_dutch(): void
    {
        $missing = $this->from('/login')->followingRedirects()->post('/login', []);
        $missing->assertOk();
        $missing->assertSee('Vul een e-mailadres in.');
        $missing->assertSee('Vul een wachtwoord in.');

        $invalidEmail = $this->from('/login')->followingRedirects()->post('/login', [
            'email' => 'geen-email',
            'password' => 'password',
        ]);
        $invalidEmail->assertOk();
        $invalidEmail->assertSee('Vul een geldig e-mailadres in.');

        $user = User::factory()->create();
        $failed = $this->from('/login')->followingRedirects()->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);
        $failed->assertOk();
        $failed->assertSee('Deze combinatie van e-mailadres en wachtwoord is niet bekend.');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from('/login')->post('/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ]);
        }

        $throttled = $this->from('/login')->followingRedirects()->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);
        $throttled->assertOk();
        $throttled->assertSee('Te veel inlogpogingen.');
    }

    public function test_login_screen_does_not_link_to_registration(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertDontSee('Account aanmaken');
        $response->assertDontSee(route('register'), false);
        $response->assertDontSee('/register', false);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
