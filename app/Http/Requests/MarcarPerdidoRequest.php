<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MarcarPerdidoRequest extends FormRequest
{
    protected $errorBag = 'perdido';

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('prospecto'));
    }

    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['motivo.required' => 'Indique el motivo de la pérdida.'];
    }
}
