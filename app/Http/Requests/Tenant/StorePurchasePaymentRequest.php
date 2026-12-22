<?php

namespace App\Http\Requests\Tenant;

use App\Models\PurchasePayment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchasePaymentRequest extends FormRequest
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
            'amount' => ['required', 'numeric', 'gt:0'],
            'method' => ['required', 'string', Rule::in(array_keys(PurchasePayment::methodLabels()))],
            'paid_at' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => 'Indica el monto del pago.',
            'amount.numeric' => 'El monto del pago debe ser numérico.',
            'amount.gt' => 'El monto del pago debe ser mayor que cero.',
            'method.required' => 'Selecciona el método de pago.',
            'method.in' => 'El método de pago no es válido.',
            'paid_at.required' => 'Indica la fecha del pago.',
            'paid_at.date_format' => 'La fecha del pago no es válida.',
            'reference.max' => 'La referencia no puede superar 120 caracteres.',
            'notes.max' => 'Las notas no pueden superar 1000 caracteres.',
        ];
    }
}
