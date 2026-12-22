<?php

namespace App\Http\Requests\Tenant;

use App\Tenancy\TenantAccess;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCreditNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && app(TenantAccess::class)->can($this->user(), $tenant, 'returns.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'refund_method' => ['required', 'string', Rule::in(['cash', 'card', 'transfer'])],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'refund_method.required' => 'Selecciona el método de reembolso.',
            'refund_method.in' => 'El método de reembolso debe ser efectivo, tarjeta o transferencia.',
            'notes.max' => 'Las notas no pueden superar los 1000 caracteres.',
            'items.required' => 'Indica al menos una cantidad a devolver.',
            'items.min' => 'Indica al menos una cantidad a devolver.',
            'items.*.sale_item_id.required' => 'Cada línea debe referenciar un producto vendido.',
            'items.*.sale_item_id.integer' => 'La línea de venta no es válida.',
            'items.*.quantity.required' => 'Cada línea debe incluir cantidad.',
            'items.*.quantity.numeric' => 'La cantidad debe ser numérica.',
            'items.*.quantity.min' => 'La cantidad no puede ser negativa.',
        ];
    }
}
