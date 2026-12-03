<?php

namespace App\Http\Requests;

class UpdateProspectoRequest extends StoreProspectoRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('prospecto'));
    }

    public function rules(): array
    {
        $reglas = parent::rules();
        unset($reglas['proximo_seguimiento'], $reglas['hora_seguimiento']); // fecha y hora se cambian con "Reprogramar"

        return $reglas;
    }
}
