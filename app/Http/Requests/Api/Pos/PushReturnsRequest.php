<?php

namespace App\Http\Requests\Api\Pos;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PushReturnsRequest extends FormRequest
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
            'returns' => ['required', 'array', 'min:1', 'max:200'],
            'returns.*.uuid' => ['required', 'uuid'],
            'returns.*.sale_uuid' => ['required', 'uuid'],
            'returns.*.cash_session_uuid' => ['nullable', 'uuid'],
            'returns.*.cashier_uuid' => ['required', 'uuid'],
            'returns.*.refund_method' => ['required', 'string', Rule::in(['cash', 'card', 'transfer'])],
            'returns.*.returned_at' => ['nullable', 'date'],
            'returns.*.notes' => ['nullable', 'string', 'max:1000'],
            'returns.*.items' => ['required', 'array', 'min:1'],
            'returns.*.items.*.product_uuid' => ['required', 'uuid'],
            'returns.*.items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'returns.required' => 'Envía al menos una devolución.',
            'returns.min' => 'Envía al menos una devolución.',
            'returns.*.uuid.required' => 'Cada devolución debe incluir su UUID.',
            'returns.*.uuid.uuid' => 'El UUID de la devolución no es válido.',
            'returns.*.sale_uuid.required' => 'Cada devolución debe incluir la venta original.',
            'returns.*.sale_uuid.uuid' => 'El UUID de la venta no es válido.',
            'returns.*.cash_session_uuid.uuid' => 'El UUID de la sesión de caja no es válido.',
            'returns.*.cashier_uuid.required' => 'Cada devolución debe incluir el cajero.',
            'returns.*.cashier_uuid.uuid' => 'El UUID del cajero no es válido.',
            'returns.*.refund_method.required' => 'Cada devolución debe incluir el método de reembolso.',
            'returns.*.refund_method.in' => 'El método de reembolso debe ser cash, card o transfer.',
            'returns.*.items.required' => 'Cada devolución debe incluir al menos una línea.',
            'returns.*.items.min' => 'Cada devolución debe incluir al menos una línea.',
            'returns.*.items.*.product_uuid.required' => 'Cada línea debe incluir el UUID del producto.',
            'returns.*.items.*.product_uuid.uuid' => 'El UUID del producto no es válido.',
            'returns.*.items.*.quantity.required' => 'Cada línea debe incluir cantidad.',
            'returns.*.items.*.quantity.gt' => 'La cantidad a devolver debe ser mayor que cero.',
            'returns.*.returned_at.date' => 'La fecha de devolución no es válida.',
        ];
    }
}
