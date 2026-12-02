<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\SeguimientoService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Los 8 prospectos de ejemplo de referencia/seed.py, con fechas relativas a $hoy
 * para que siempre haya recordatorios vencidos (2), de hoy (2) y próximos (2), más 1 ganado y 1 perdido.
 * Todo pasa por SeguimientoService, así se aplican las mismas reglas que en el uso diario.
 */
class DatosDemo
{
    /**
     * @param  array<string, User|null>  $responsables  clave del prospecto => usuario responsable
     * @return array<string, int> clave => id del prospecto
     */
    public static function cargar(SeguimientoService $svc, ?CarbonInterface $hoy = null, array $responsables = []): array
    {
        $hoy = $svc->hoy($hoy);
        $d = fn (int $n): string => $hoy->addDays($n)->toDateString();
        $hace = fn (int $n): CarbonImmutable => $hoy->subDays($n);
        $p = [];
        $u = fn (string $clave): ?User => $responsables[$clave] ?? null;

        $nuevo = function (string $clave, int $haceDias, array $datos) use ($svc, $hace, $u, &$p) {
            $datos['responsable_id'] = $u($clave)?->id;
            $p[$clave] = $svc->crearProspecto($datos, $u($clave), $hace($haceDias));

            return $p[$clave];
        };
        // Cada contacto se registra "el día en que ocurrió", así el cambio de estado que provoca
        // queda en el historial con la misma fecha que el contacto.
        $contacto = function (string $clave, array $datos, ?CarbonInterface $hoyContacto = null) use ($svc, $u, $hoy, &$p) {
            $dia = $hoyContacto ?? (isset($datos['fecha']) ? $svc->fecha($datos['fecha']) : $hoy);

            return $svc->registrarContacto($p[$clave], $datos, $u($clave), $dia);
        };

        $nuevo('libreria', 12, [
            'nombre' => 'Carla Mendoza', 'empresa' => 'Librería Book Lovers', 'telefono' => '987 654 321',
            'email' => 'carla@booklovers.pe', 'servicio' => 'tienda_virtual', 'origen' => 'formulario_web',
            'valor_estimado' => 4500, 'proximo_seguimiento' => $d(0),
            'notas' => 'Quiere vender libros en inglés con pasarela de pago.',
        ]);
        $contacto('libreria', ['medio' => 'whatsapp', 'resumen' => 'Primer contacto, envió lista de productos.',
            'proximo_seguimiento' => $d(-8), 'fecha' => $d(-11)]);
        $contacto('libreria', ['medio' => 'videollamada', 'resumen' => 'Reunión de requerimientos.',
            'proximo_seguimiento' => $d(-4), 'fecha' => $d(-7), 'nuevo_estado' => 'cotizacion_enviada']);
        $contacto('libreria', ['medio' => 'correo', 'resumen' => 'Se reenvió cotización con 2 opciones.',
            'proximo_seguimiento' => $d(0), 'fecha' => $d(-3)]);

        $nuevo('uniformes', 10, [
            'nombre' => 'Jorge Quispe', 'empresa' => 'Uniformes Andinos SAC', 'telefono' => '+51 999 111 222',
            'email' => 'jquispe@uniformesandinos.pe', 'servicio' => 'diseno_web', 'origen' => 'whatsapp',
            'valor_estimado' => 2200, 'proximo_seguimiento' => $d(1),
        ]);
        $contacto('uniformes', ['medio' => 'llamada', 'resumen' => 'Interesado en landing page corporativa.',
            'proximo_seguimiento' => $d(-5), 'fecha' => $d(-9)]);
        $contacto('uniformes', ['medio' => 'whatsapp', 'resumen' => 'No respondió; se dejó mensaje.',
            'proximo_seguimiento' => $d(-2), 'fecha' => $d(-6)]);              // → VENCIDO

        $nuevo('consultora', 6, [                                                // sin contactar y vencido
            'nombre' => 'Patricia Rojas', 'empresa' => 'Rojas & Asociados Contadores', 'telefono' => '955 333 444',
            'email' => 'projas@rojasasoc.pe', 'servicio' => 'seo', 'origen' => 'referido',
            'valor_estimado' => 1800, 'proximo_seguimiento' => $d(-1),
        ]);

        $nuevo('importadora', 5, [
            'nombre' => 'Luis Paredes', 'empresa' => 'Chevere Imports', 'telefono' => '944 222 777',
            'email' => 'lparedes@chevereimports.pe', 'servicio' => 'catalogo_whatsapp', 'origen' => 'redes_sociales',
            'valor_estimado' => 1500, 'proximo_seguimiento' => $d(2),
        ]);
        $contacto('importadora', ['medio' => 'llamada', 'resumen' => 'Pidió demo del catálogo.',
            'proximo_seguimiento' => $d(2), 'fecha' => $d(-4)]);

        $nuevo('energia', 20, [
            'nombre' => 'Marco Salazar', 'empresa' => 'Beltec Energía', 'telefono' => '933 100 200',
            'email' => 'msalazar@beltec.pe', 'servicio' => 'aplicacion_web', 'origen' => 'llamada',
            'valor_estimado' => 15000, 'proximo_seguimiento' => $d(1),
        ]);
        $contacto('energia', ['medio' => 'reunion', 'resumen' => 'Presentación de alcance del sistema.',
            'proximo_seguimiento' => $d(-10), 'fecha' => $d(-18), 'nuevo_estado' => 'cotizacion_enviada']);
        $contacto('energia', ['medio' => 'videollamada', 'resumen' => 'Negociando alcance y plazos.',
            'proximo_seguimiento' => $d(1), 'fecha' => $d(-2), 'nuevo_estado' => 'negociacion']);

        $nuevo('ganado', 30, [
            'nombre' => 'Ana Torres', 'empresa' => 'Grupo IEC', 'telefono' => '922 555 666',
            'email' => 'atorres@grupoiec.pe', 'servicio' => 'diseno_web', 'origen' => 'referido',
            'valor_estimado' => 3000, 'proximo_seguimiento' => $d(-25),
        ]);
        $contacto('ganado', ['medio' => 'reunion', 'resumen' => 'Aprobó la propuesta.', 'fecha' => $d(-20),
            'nuevo_estado' => 'ganado'], $hace(20));

        $nuevo('perdido', 25, [
            'nombre' => 'Diego Vega', 'empresa' => 'Vega Repuestos', 'telefono' => '911 808 909',
            'email' => 'dvega@vegarepuestos.pe', 'servicio' => 'marketing_digital', 'origen' => 'formulario_web',
            'valor_estimado' => 1200, 'proximo_seguimiento' => $d(-20),
        ]);
        $contacto('perdido', ['medio' => 'correo', 'resumen' => 'Envió cotización de campañas.',
            'proximo_seguimiento' => $d(-15), 'fecha' => $d(-22), 'nuevo_estado' => 'cotizacion_enviada']);
        $svc->cambiarEstado($p['perdido'], 'perdido', 'Presupuesto muy bajo', $u('perdido'), $hace(14));

        $nuevo('correos', 0, [                                                   // recién registrado, para hoy
            'nombre' => 'Rosa Delgado', 'empresa' => 'Delgado Ingeniería', 'telefono' => '966 777 123',
            'email' => 'rdelgado@delgadoing.pe', 'servicio' => 'correos_corporativos', 'origen' => 'llamada',
            'valor_estimado' => 600, 'proximo_seguimiento' => $d(0),
        ]);

        return array_map(fn ($x) => $x->id, $p);
    }
}
