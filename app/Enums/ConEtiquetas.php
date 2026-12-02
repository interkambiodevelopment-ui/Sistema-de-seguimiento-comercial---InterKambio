<?php

namespace App\Enums;

/**
 * Utilidades comunes para los enums con etiqueta en español.
 */
trait ConEtiquetas
{
    abstract public function label(): string;

    /** @return array<string, string> valor => etiqueta, para listas desplegables */
    public static function opciones(): array
    {
        $out = [];
        foreach (self::cases() as $caso) {
            $out[$caso->value] = $caso->label();
        }

        return $out;
    }

    /** @return list<string> */
    public static function valores(): array
    {
        return array_column(self::cases(), 'value');
    }
}
