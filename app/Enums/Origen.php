<?php

namespace App\Enums;

enum Origen: string
{
    use ConEtiquetas;

    case Whatsapp = 'whatsapp';
    case FormularioWeb = 'formulario_web';
    case Llamada = 'llamada';
    case Correo = 'correo';
    case RedesSociales = 'redes_sociales';
    case Referido = 'referido';
    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Whatsapp => 'WhatsApp',
            self::FormularioWeb => 'Formulario web',
            self::Llamada => 'Llamada',
            self::Correo => 'Correo',
            self::RedesSociales => 'Redes sociales',
            self::Referido => 'Referido',
            self::Otro => 'Otro',
        };
    }
}
