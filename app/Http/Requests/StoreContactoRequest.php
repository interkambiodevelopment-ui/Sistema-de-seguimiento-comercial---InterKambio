<?php

namespace App\Http\Requests;

use App\Enums\Estado;
use App\Enums\Medio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreContactoRequest extends FormRequest
{
    protected $errorBag = 'contacto';

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('prospecto'));
    }

    public function rules(): array
    {
        $permitidos = array_map(fn (Estado $e) => $e->value, [...Estado::abiertos(), Estado::Ganado]);

        return [
            'medio' => ['required', Rule::in(array_keys(Medio::opcionesManuales()))],
            'resumen' => ['required', 'string', 'max:5000'],
            'fecha' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'proximo_seguimiento' => ['nullable', 'date_format:Y-m-d'],
            'hora_seguimiento' => ['nullable', 'date_format:H:i'],
            'nuevo_estado' => ['nullable', Rule::in($permitidos)],
        ];
    }

    public function messages(): array
    {
        return [
            'fecha.before_or_equal' => 'La fecha del contacto no puede ser futura.',
            'hora_seguimiento.date_format' => 'La hora debe tener el formato HH:MM (por ejemplo 15:30).',
            'nuevo_estado.in' => 'Elija un estado abierto o Ganado. Para Perdido use «Marcar como perdido».',
        ];
    }
}
