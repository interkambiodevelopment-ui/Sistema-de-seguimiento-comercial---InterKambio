<?php

namespace Tests\Unit;

use App\Enums\Estado;
use App\Enums\Medio;
use App\Enums\Origen;
use App\Enums\Servicio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EnumsYEsquemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_enums_tienen_las_etiquetas_en_espanol(): void
    {
        $this->assertSame([
            'Diseño web', 'Tienda virtual', 'Catálogo con WhatsApp', 'Aplicación web a medida',
            'Marketing digital', 'Posicionamiento SEO', 'Correos corporativos',
            'Soporte TI (presencial y remoto)', 'Consultoría informática', 'Configuración de firewall', 'Cableado de red', 'Auditoría de ciberseguridad', 'Implementación de VPN',
        ], array_values(Servicio::opciones()));
        $this->assertSame(['WhatsApp', 'Formulario web', 'Llamada', 'Correo', 'Redes sociales', 'Referido', 'Otro'],
            array_values(Origen::opciones()));
        $this->assertSame(['WhatsApp', 'Llamada', 'Correo', 'Reunión', 'Videollamada'], array_values(Medio::opcionesManuales()));
        $this->assertSame(['Nuevo', 'Contactado', 'Cotización enviada', 'Negociación', 'Ganado', 'Perdido'],
            array_values(Estado::opciones()));
    }

    public function test_estados_abiertos_cerrados_y_plazos_configurables(): void
    {
        $this->assertTrue(Estado::Ganado->esCerrado());
        $this->assertTrue(Estado::Perdido->esCerrado());
        $this->assertTrue(Estado::Negociacion->esAbierto());
        $this->assertSame(3, Estado::Contactado->diasSeguimiento());
        $this->assertSame(2, Estado::CotizacionEnviada->diasSeguimiento());
        $this->assertSame(2, Estado::Negociacion->diasSeguimiento());
        $this->assertSame(1, Estado::Nuevo->diasSeguimiento());
    }

    public function test_migraciones_crean_las_tablas(): void
    {
        $this->assertTrue(Schema::hasColumns('prospectos', [
            'nombre', 'empresa', 'telefono', 'email', 'servicio', 'origen', 'valor_estimado', 'estado',
            'notas', 'proximo_seguimiento', 'motivo_perdida', 'responsable_id', 'created_at', 'updated_at',
        ]));
        $this->assertTrue(Schema::hasColumns('contactos', [
            'prospecto_id', 'user_id', 'fecha', 'medio', 'resumen', 'proximo_seguimiento',
        ]));
        $this->assertTrue(Schema::hasColumns('historial_estados', [
            'prospecto_id', 'user_id', 'fecha', 'estado_anterior', 'estado_nuevo', 'nota',
        ]));
        $this->assertTrue(Schema::hasColumn('users', 'rol'));
    }
}
