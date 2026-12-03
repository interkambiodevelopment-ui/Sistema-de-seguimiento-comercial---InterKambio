<?php

namespace App\Http\Requests;

use App\Enums\Origen;
use App\Enums\Servicio;
use App\Models\Prospecto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProspectoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Prospecto::class);
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'empresa' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:40', 'required_without:email'],
            'email' => ['nullable', 'email', 'max:255', 'required_without:telefono'],
            'servicio' => ['required', Rule::enum(Servicio::class)],
            'origen' => ['nullable', Rule::enum(Origen::class)],
            'valor_estimado' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'notas' => ['nullable', 'string', 'max:5000'],
            'proximo_seguimiento' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'hora_seguimiento' => ['nullable', 'date_format:H:i'],
            'responsable_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ];
    }

    public function messages(): array
    {
        return [
            'telefono.required_without' => 'Debe indicar al menos un teléfono o un correo.',
            'email.required_without' => 'Debe indicar al menos un teléfono o un correo.',
            'proximo_seguimiento.after_or_equal' => 'La fecha de seguimiento no puede ser anterior a hoy.',
            'hora_seguimiento.date_format' => 'La hora debe tener el formato HH:MM (por ejemplo 15:30).',
            'valor_estimado.min' => 'El valor estimado no puede ser negativo.',
        ];
    }
}
