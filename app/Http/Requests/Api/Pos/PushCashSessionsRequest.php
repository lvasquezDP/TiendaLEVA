<?php

namespace App\Http\Requests\Api\Pos;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PushCashSessionsRequest extends FormRequest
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
            'events' => ['required', 'array', 'min:1', 'max:200'],
            'events.*.uuid' => ['required', 'uuid'],
            'events.*.type' => ['required', 'string', 'in:opened,closed'],
            'events.*.opened_at' => ['nullable', 'date'],
            'events.*.closed_at' => ['nullable', 'date'],
            'events.*.opening_amount' => ['nullable', 'numeric', 'min:0'],
            'events.*.counted_amount' => ['nullable', 'numeric', 'min:0'],
            'events.*.cashier_uuid' => ['nullable', 'uuid'],
            'events.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'events.required' => 'Envía al menos un evento de caja.',
            'events.min' => 'Envía al menos un evento de caja.',
            'events.*.uuid.required' => 'Cada evento de caja debe incluir su UUID.',
            'events.*.uuid.uuid' => 'El UUID de la sesión de caja no es válido.',
            'events.*.type.required' => 'Cada evento debe incluir su tipo.',
            'events.*.type.in' => 'El tipo de evento debe ser opened o closed.',
            'events.*.opened_at.date' => 'La fecha de apertura no es válida.',
            'events.*.closed_at.date' => 'La fecha de cierre no es válida.',
            'events.*.opening_amount.numeric' => 'El fondo inicial debe ser numérico.',
            'events.*.opening_amount.min' => 'El fondo inicial no puede ser negativo.',
            'events.*.counted_amount.numeric' => 'El efectivo contado debe ser numérico.',
            'events.*.counted_amount.min' => 'El efectivo contado no puede ser negativo.',
            'events.*.cashier_uuid.uuid' => 'El UUID del cajero no es válido.',
        ];
    }
}
