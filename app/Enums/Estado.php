<?php

namespace App\Enums;

/**
 * Embudo comercial: Nuevo → Contactado → Cotización enviada → Negociación → Ganado / Perdido.
 */
enum Estado: string
{
    use ConEtiquetas;

    case Nuevo = 'nuevo';
    case Contactado = 'contactado';
    case CotizacionEnviada = 'cotizacion_enviada';
    case Negociacion = 'negociacion';
    case Ganado = 'ganado';
    case Perdido = 'perdido';

    public function label(): string
    {
        return match ($this) {
            self::Nuevo => 'Nuevo',
            self::Contactado => 'Contactado',
            self::CotizacionEnviada => 'Cotización enviada',
            self::Negociacion => 'Negociación',
            self::Ganado => 'Ganado',
            self::Perdido => 'Perdido',
        };
    }

    /** Clase de color de Bootstrap para la etiqueta del estado. */
    public function color(): string
    {
        return match ($this) {
            self::Nuevo => 'secondary',
            self::Contactado => 'info',
            self::CotizacionEnviada => 'primary',
            self::Negociacion => 'warning',
            self::Ganado => 'success',
            self::Perdido => 'danger',
        };
    }

    public function esCerrado(): bool
    {
        return $this === self::Ganado || $this === self::Perdido;
    }

    public function esAbierto(): bool
    {
        return ! $this->esCerrado();
    }

    /** @return list<self> */
    public static function abiertos(): array
    {
        return [self::Nuevo, self::Contactado, self::CotizacionEnviada, self::Negociacion];
    }

    /** @return list<self> */
    public static function cerrados(): array
    {
        return [self::Ganado, self::Perdido];
    }

    /** Días por defecto hasta el próximo seguimiento (config/seguimiento.php). */
    public function diasSeguimiento(): int
    {
        return (int) config('seguimiento.dias_seguimiento.'.$this->value, config('seguimiento.dias_seguimiento_defecto', 3));
    }
}
