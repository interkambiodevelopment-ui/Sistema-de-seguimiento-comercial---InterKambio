<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReprogramarRequest extends FormRequest
{
    protected $errorBag = 'reprogramar';

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('prospecto'));
    }

    public function rules(): array
    {
        return [
            'proximo_seguimiento' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'hora_seguimiento' => ['nullable', 'date_format:H:i'],
        ];
    }

    public function messages(): array
    {
        return [
            'proximo_seguimiento.after_or_equal' => 'La fecha de seguimiento no puede ser anterior a hoy.',
            'hora_seguimiento.date_format' => 'La hora debe tener el formato HH:MM (por ejemplo 15:30).',
        ];
    }
}
