<?php

namespace App\Http\Requests\Api\Pos;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PushCashMovementsRequest extends FormRequest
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
            'movements' => ['required', 'array', 'min:1', 'max:200'],
            'movements.*.uuid' => ['required', 'uuid'],
            'movements.*.cash_session_uuid' => ['required', 'uuid'],
            'movements.*.type' => ['required', 'string', 'in:withdrawal,deposit,adjustment'],
            'movements.*.amount' => ['required', 'numeric'],
            'movements.*.reason' => ['required', 'string', 'max:255'],
            'movements.*.cashier_uuid' => ['required', 'uuid'],
            'movements.*.occurred_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'movements.required' => 'Envía al menos un movimiento de efectivo.',
            'movements.min' => 'Envía al menos un movimiento de efectivo.',
            'movements.*.uuid.required' => 'Cada movimiento debe incluir su UUID.',
            'movements.*.uuid.uuid' => 'El UUID del movimiento no es válido.',
            'movements.*.cash_session_uuid.required' => 'Cada movimiento debe incluir la sesión de caja.',
            'movements.*.cash_session_uuid.uuid' => 'El UUID de la sesión de caja no es válido.',
            'movements.*.type.required' => 'Cada movimiento debe incluir su tipo.',
            'movements.*.type.in' => 'El tipo de movimiento debe ser withdrawal, deposit o adjustment.',
            'movements.*.amount.required' => 'Cada movimiento debe incluir un monto.',
            'movements.*.amount.numeric' => 'El monto del movimiento debe ser numérico.',
            'movements.*.reason.required' => 'El motivo del movimiento es obligatorio.',
            'movements.*.reason.max' => 'El motivo no puede superar 255 caracteres.',
            'movements.*.cashier_uuid.required' => 'El movimiento debe incluir el cajero.',
            'movements.*.cashier_uuid.uuid' => 'El UUID del cajero no es válido.',
            'movements.*.occurred_at.date' => 'La fecha del movimiento no es válida.',
        ];
    }
}
