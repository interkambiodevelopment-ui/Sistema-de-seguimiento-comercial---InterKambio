<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Datos del formulario de interkambio.pe. Acepta los nombres propios del sistema y también los
 * nombres por defecto de Contact Form 7 (your-name, your-email, your-subject, your-message).
 * Responde siempre en JSON.
 */
class FormularioWebRequest extends FormRequest
{
    /** campo del sistema => nombres aceptados, en orden de preferencia */
    public const ALIAS = [
        'nombre' => ['nombre', 'your-name', 'name'],
        'email' => ['email', 'your-email', 'correo'],
        'telefono' => ['telefono', 'your-phone', 'your-tel', 'phone', 'tel'],
        'empresa' => ['empresa', 'your-company', 'company'],
        'servicio' => ['servicio', 'your-service', 'service'],
        'asunto' => ['asunto', 'your-subject', 'subject'],
        'mensaje' => ['mensaje', 'your-message', 'message'],
    ];

    public function authorize(): bool
    {
        return true; // la autoriza el middleware del token
    }

    protected function prepareForValidation(): void
    {
        $entrada = $this->all();
        // JSON que no se pudo leer por venir en otra codificación (p. ej. Windows-1252)
        if ($entrada === [] && $this->isJson() && $this->getContent() !== '') {
            $entrada = json_decode(self::aUtf8($this->getContent()), true) ?: [];
        }

        $datos = [];
        foreach (self::ALIAS as $campo => $nombres) {
            foreach ($nombres as $n) {
                $valor = $entrada[$n] ?? null;
                if (is_array($valor)) {          // CF7 envía los select como arreglo
                    $valor = implode(', ', array_filter($valor, 'is_scalar'));
                }
                if (is_scalar($valor) && trim((string) $valor) !== '') {
                    $datos[$campo] = trim(self::aUtf8((string) $valor));
                    break;
                }
            }
        }
        $this->replace($datos);
    }

    /** Convierte a UTF-8 un texto que llegó en Windows-1252 / Latin-1 (MySQL rechaza bytes inválidos). */
    public static function aUtf8(string $texto): string
    {
        return mb_check_encoding($texto, 'UTF-8') ? $texto : mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', 'required_without:telefono'],
            'telefono' => ['nullable', 'string', 'max:40', 'required_without:email'],
            'empresa' => ['nullable', 'string', 'max:255'],
            'servicio' => ['nullable', 'string', 'max:100'],
            'asunto' => ['nullable', 'string', 'max:255'],
            'mensaje' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required_without' => 'Debe indicar al menos un teléfono o un correo.',
            'telefono.required_without' => 'Debe indicar al menos un teléfono o un correo.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'ok' => false,
            'message' => 'Datos no válidos.',
            'errors' => $validator->errors(),
        ], 422));
    }
}
