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

    public function label(): string
    {
        return match ($this) {
            self::Whatsapp => 'WhatsApp',
            self::Llamada => 'Llamada',
            self::Correo => 'Correo',
            self::Reunion => 'Reunión',
            self::Videollamada => 'Videollamada',
        };
    }
}
