<?php

namespace App\Http\Requests\Api\Pos;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ClaimPosNumberRangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'series' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9-]+$/'],
            'size' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'series.regex' => 'La serie debe tener entre 1 y 10 caracteres (letras, números o guiones).',
            'size.integer' => 'El tamaño del rango debe ser un número entero.',
            'size.min' => 'El tamaño del rango debe ser mayor que cero.',
        ];
    }
}
