<?php

namespace App\Http\Requests\Api\Pos;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PushSalesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $sales = $this->input('sales');

        if (! is_array($sales)) {
            return;
        }

        foreach ($sales as $index => $sale) {
            if (is_array($sale) && ! array_key_exists('sold_at', $sale) && array_key_exists('created_at', $sale)) {
                $sales[$index]['sold_at'] = $sale['created_at'];
            }
        }

        $this->merge(['sales' => $sales]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sales' => ['required', 'array', 'min:1', 'max:200'],
            'sales.*.uuid' => ['required', 'uuid'],
            'sales.*.series' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9-]+$/'],
            'sales.*.number' => ['required', 'integer', 'min:1'],
            'sales.*.sold_at' => ['nullable', 'date'],
            'sales.*.cash_session_uuid' => ['nullable', 'uuid'],
            'sales.*.cashier_uuid' => ['nullable', 'uuid'],
            'sales.*.notes' => ['nullable', 'string', 'max:1000'],
            'sales.*.totals' => ['nullable', 'array'],
            'sales.*.totals.subtotal' => ['nullable', 'numeric'],
            'sales.*.totals.tax_total' => ['nullable', 'numeric'],
            'sales.*.totals.total' => ['nullable', 'numeric'],
            'sales.*.tip_amount' => ['nullable', 'numeric', 'min:0'],
            'sales.*.adjustment_amount' => ['nullable'],
            'sales.*.adjustment_reason' => ['nullable', 'string', 'max:120'],
            'sales.*.items' => ['required', 'array', 'min:1'],
            'sales.*.items.*.product_uuid' => ['required', 'uuid'],
            'sales.*.items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'sales.*.items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'sales.*.items.*.discount_type' => ['nullable', 'string', 'in:percent,amount'],
            'sales.*.items.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'sales.*.items.*.discount_reason' => ['nullable', 'string', 'max:120'],
            'sales.*.items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sales.*.items.*.tax_included' => ['nullable', 'boolean'],
            'sales.*.payments' => ['required', 'array', 'min:1'],
            'sales.*.payments.*.method' => ['required', 'string', 'max:30'],
            'sales.*.payments.*.amount' => ['required', 'numeric', 'min:0'],
            'sales.*.payments.*.reference' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sales.required' => 'Envía al menos una venta.',
            'sales.min' => 'Envía al menos una venta.',
            'sales.*.uuid.required' => 'Cada venta debe incluir su UUID.',
            'sales.*.uuid.uuid' => 'El UUID de la venta no es válido.',
            'sales.*.series.required' => 'Cada venta debe incluir su serie de folio.',
            'sales.*.series.regex' => 'La serie del folio no es válida.',
            'sales.*.number.required' => 'Cada venta debe incluir su número de folio.',
            'sales.*.number.min' => 'El número de folio no es válido.',
            'sales.*.items.required' => 'Cada venta debe incluir al menos una línea.',
            'sales.*.items.min' => 'Cada venta debe incluir al menos una línea.',
            'sales.*.items.*.product_uuid.required' => 'Cada línea debe incluir el UUID del producto.',
            'sales.*.items.*.product_uuid.uuid' => 'El UUID del producto no es válido.',
            'sales.*.items.*.quantity.required' => 'Cada línea debe incluir cantidad.',
            'sales.*.items.*.quantity.gt' => 'La cantidad debe ser mayor que cero.',
            'sales.*.items.*.unit_price.required' => 'Cada línea debe incluir precio unitario.',
            'sales.*.items.*.unit_price.min' => 'El precio unitario no puede ser negativo.',
            'sales.*.payments.required' => 'Cada venta debe incluir al menos un pago.',
            'sales.*.payments.min' => 'Cada venta debe incluir al menos un pago.',
            'sales.*.payments.*.method.required' => 'Cada pago debe incluir método.',
            'sales.*.payments.*.amount.required' => 'Cada pago debe incluir monto.',
            'sales.*.payments.*.amount.min' => 'El monto del pago no puede ser negativo.',
            'sales.*.items.*.discount_type.in' => 'El tipo de descuento debe ser percent o amount.',
            'sales.*.items.*.discount_value.numeric' => 'El valor del descuento debe ser numérico.',
            'sales.*.items.*.discount_value.min' => 'El descuento no puede ser negativo.',
            'sales.*.items.*.discount_reason.max' => 'El motivo del descuento no puede superar los 120 caracteres.',
            'sales.*.tip_amount.numeric' => 'La propina debe ser numérica.',
            'sales.*.tip_amount.min' => 'La propina no puede ser negativa.',
            'sales.*.adjustment_reason.max' => 'El motivo del ajuste no puede superar los 120 caracteres.',
            'sales.*.items.*.tax_included.boolean' => 'El campo impuesto incluido debe ser verdadero o falso.',
            'sales.*.sold_at.date' => 'La fecha de venta no es válida.',
            'sales.*.cash_session_uuid.uuid' => 'El UUID de la sesión de caja no es válido.',
            'sales.*.cashier_uuid.uuid' => 'El UUID del cajero no es válido.',
        ];
    }
}
