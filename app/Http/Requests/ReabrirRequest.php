<?php

namespace App\Http\Requests;

use App\Enums\Estado;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReabrirRequest extends FormRequest
{
    protected $errorBag = 'reabrir';

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('prospecto'));
    }

    public function rules(): array
    {
        return [
            'estado' => ['required', Rule::in(array_map(fn (Estado $e) => $e->value, Estado::abiertos()))],
        ];
    }
}
