<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_is_available_to_guests(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Iniciar sesión');
        $response->assertSee('Control Vehicular y Administración de Facturación');
        $response->assertSee('login-policial.png');
        $response->assertDontSee('id="desktop-sidebar"', false);
        $response->assertDontSee('id="mobile-drawer"', false);
    }

    public function test_authenticated_users_are_redirected_from_login(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/login')
            ->assertRedirect('/');
    }

    public function test_login_requires_email_and_password(): void
    {
        $this->post('/login', [])
            ->assertSessionHasErrors(['email', 'password']);
    }

    public function test_user_with_valid_credentials_is_authenticated_and_redirected_home(): void
    {
        $user = User::factory()->create([
            'email' => 'usuario@example.com',
            'password' => 'contrasena-segura',
        ]);

        $response = $this->post('/login', [
            'email' => 'usuario@example.com',
            'password' => 'contrasena-segura',
        ]);

        $response->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        User::factory()->create([
            'email' => 'usuario@example.com',
            'password' => 'contrasena-segura',
        ]);

        $response = $this->post('/login', [
            'email' => 'usuario@example.com',
            'password' => 'incorrecta',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $response->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_guest_cannot_access_logout_action(): void
    {
        $this->post('/logout')->assertRedirect('/login');
    }

    public function test_login_attempts_are_throttled(): void
    {
        User::factory()->create([
            'email' => 'limitado@example.com',
            'password' => 'contrasena-segura',
        ]);

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $response = $this->post('/login', [
                'email' => 'limitado@example.com',
                'password' => 'incorrecta',
            ]);
        }

        $response->assertTooManyRequests();
    }
}
