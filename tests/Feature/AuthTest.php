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

    public function test_sesion_vencida_vuelve_al_login_con_aviso_en_vez_de_419(): void
    {
        // En pruebas Laravel no verifica el token CSRF; se simula el error que lanzaría.
        \Illuminate\Support\Facades\Route::middleware('web')->post('/_prueba-token', function () {
            throw new \Illuminate\Session\TokenMismatchException('CSRF token mismatch.');
        });

        $this->from('/login')->post('/_prueba-token', ['email' => 'a@b.pe', 'password' => 'secreta'])
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Tu sesión expiró. Vuelve a intentarlo.')
            ->assertSessionHasInput('email', 'a@b.pe')
            ->assertSessionMissing('_old_input.password');

        $this->get('/login')->assertSee('Tu sesión expiró');
    }
}
