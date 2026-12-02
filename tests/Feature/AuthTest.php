<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_sin_sesion_se_redirige_al_login(): void
    {
        foreach (['/', '/prospectos', '/prospectos/nuevo', '/prospectos/exportar', '/embudo', '/usuarios'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->post('/prospectos', ['nombre' => 'X'])->assertRedirect('/login');
    }

    public function test_login_con_credenciales_correctas(): void
    {
        $u = User::factory()->create(['email' => 'ana@interkambio.test', 'password' => 'secreta123']);

        $this->post('/login', ['email' => 'ana@interkambio.test', 'password' => 'secreta123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($u);
        $this->get('/')->assertOk();
    }

    public function test_login_con_contrasena_incorrecta_muestra_error_en_espanol(): void
    {
        User::factory()->create(['email' => 'ana@interkambio.test', 'password' => 'secreta123']);

        $this->from('/login')->post('/login', ['email' => 'ana@interkambio.test', 'password' => 'otra'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'El correo o la contraseña no son correctos.']);
        $this->assertGuest();
    }

    public function test_cerrar_sesion(): void
    {
        $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }
}
