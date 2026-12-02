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
        unset($reglas['proximo_seguimiento']); // la fecha se cambia con "Reprogramar"

        return $reglas;
    }
}
