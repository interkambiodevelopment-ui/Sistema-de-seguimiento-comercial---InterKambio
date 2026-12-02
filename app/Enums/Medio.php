<?php

namespace App\Enums;

enum Medio: string
{
    use ConEtiquetas;

    case Whatsapp = 'whatsapp';
    case Llamada = 'llamada';
    case Correo = 'correo';
    case Reunion = 'reunion';
    case Videollamada = 'videollamada';

    /**
     * Mensaje que el cliente envió por el formulario de interkambio.pe (lo registra la integración).
     * No es un contacto del equipo: no cambia el estado ni cuenta para "días sin contacto".
     */
    case FormularioWeb = 'formulario_web';

    public function label(): string
    {
        return match ($this) {
            self::Whatsapp => 'WhatsApp',
            self::Llamada => 'Llamada',
            self::Correo => 'Correo',
            self::Reunion => 'Reunión',
            self::Videollamada => 'Videollamada',
            self::FormularioWeb => 'Formulario web',
        };
    }

    public function esEntrante(): bool
    {
        return $this === self::FormularioWeb;
    }

    /** @return list<self> medios que el equipo elige al registrar un contacto */
    public static function manuales(): array
    {
        return [self::Whatsapp, self::Llamada, self::Correo, self::Reunion, self::Videollamada];
    }

    /** @return array<string, string> valor => etiqueta de los medios manuales */
    public static function opcionesManuales(): array
    {
        $out = [];
        foreach (self::manuales() as $m) {
            $out[$m->value] = $m->label();
        }

        return $out;
    }
}
