<?php

namespace Tests\Feature;

use App\Models\Prospecto;
use App\Models\User;
use App\Services\SeguimientoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Botón de WhatsApp en la ficha (enlace wa.me, sin API). */
class WhatsappTest extends TestCase
{
    use RefreshDatabase;

    public static function telefonos(): array
    {
        return [
            'celular con espacios' => ['987 654 321', '51987654321'],
            'celular pegado' => ['987654321', '51987654321'],
            'con +51 y espacios' => ['+51 999 111 222', '51999111222'],
            'con 51 sin +' => ['51 999 111 222', '51999111222'],
            'con guiones' => ['987-654-321', '51987654321'],
            'internacional con +' => ['+1 305 555 0123', '13055550123'],
            'internacional con 00' => ['0034 612 345 678', '34612345678'],
            'fijo de Lima' => ['01 456 7890', null],
            'fijo sin prefijo' => ['4567890', null],
            'muy corto' => ['911', null],
            'vacío' => ['', null],
        ];
    }

    #[DataProvider('telefonos')]
    public function test_numero_whatsapp(string $telefono, ?string $esperado): void
    {
        $p = new Prospecto(['telefono' => $telefono]);
        $this->assertSame($esperado, $p->numeroWhatsapp());
    }

    public function test_url_lleva_el_mensaje_codificado(): void
    {
        $u = new User(['name' => 'Lucía Ramos']);
        $p = new Prospecto(['nombre' => 'Carla Mendoza', 'telefono' => '987 654 321', 'servicio' => 'tienda_virtual']);

        $url = $p->whatsappUrl($u);

        $this->assertStringStartsWith('https://wa.me/51987654321?text=', $url);
        $this->assertSame(
            'Hola Carla Mendoza, le saluda Lucía Ramos de Interkambio. Le escribo para dar seguimiento a su consulta sobre Tienda virtual.',
            rawurldecode(substr($url, strlen('https://wa.me/51987654321?text=')))
        );
    }

    public function test_la_ficha_muestra_el_boton_de_whatsapp(): void
    {
        $u = User::factory()->create(['name' => 'Ana']);
        $p = app(SeguimientoService::class)->crearProspecto([
            'nombre' => 'Jorge', 'servicio' => 'diseno_web', 'telefono' => '+51 999 111 222', 'responsable_id' => $u->id,
        ]);

        $this->actingAs($u)->get("/prospectos/{$p->id}")
            ->assertOk()
            ->assertSee('https://wa.me/51999111222?text=', false)
            ->assertSee('target="_blank"', false);
    }

    public function test_sin_celular_no_hay_boton(): void
    {
        $u = User::factory()->create();
        $svc = app(SeguimientoService::class);
        $soloCorreo = $svc->crearProspecto(['nombre' => 'A', 'servicio' => 'seo', 'email' => 'a@b.pe', 'responsable_id' => $u->id]);
        $fijo = $svc->crearProspecto(['nombre' => 'B', 'servicio' => 'seo', 'telefono' => '01 456 7890', 'responsable_id' => $u->id]);

        $this->actingAs($u);
        $this->get("/prospectos/{$soloCorreo->id}")->assertOk()->assertDontSee('wa.me', false);
        $this->get("/prospectos/{$fijo->id}")->assertOk()->assertDontSee('wa.me', false)->assertSee('No parece un celular');
    }
}
