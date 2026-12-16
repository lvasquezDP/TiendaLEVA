<?php

namespace App\Http\Requests\Tenant;

use App\Enums\PurchaseStatus;
use App\Models\SupplierDocument;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfirmSupplierDocumentRequest extends FormRequest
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
        $tenantId = app(TenantContext::class)->id();
        $document = $this->route('supplierDocument');
        $documentId = $document instanceof SupplierDocument ? $document->id : 0;

        return [
            'supplier_id' => [
                'required',
                'integer',
                Rule::exists('suppliers', 'id')->where('tenant_id', $tenantId),
            ],
            'warehouse_id' => [
                'required',
                'integer',
                Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId),
            ],
            'document_number' => [
                'nullable',
                'string',
                'max:80',
                Rule::unique('purchases', 'document_number')
                    ->where('tenant_id', $tenantId)
                    ->where('supplier_id', $this->input('supplier_id'))
                    ->whereNot('status', PurchaseStatus::Canceled->value),
            ],
            'purchased_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'receive' => ['boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('supplier_document_lines', 'id')
                    ->where('tenant_id', $tenantId)
                    ->where('supplier_document_id', $documentId),
            ],
            'items.*.product_id' => [
                'nullable',
                'integer',
                Rule::exists('products', 'id')->where('tenant_id', $tenantId),
            ],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.tax_included' => ['boolean'],
            'items.*.ignored' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'supplier_id.required' => 'Selecciona un proveedor.',
            'supplier_id.exists' => 'El proveedor no pertenece a esta tienda.',
            'warehouse_id.required' => 'Selecciona el almacén de destino.',
            'warehouse_id.exists' => 'El almacén no pertenece a esta tienda.',
            'document_number.unique' => 'Ya hay una compra de este proveedor con ese documento.',
            'purchased_at.required' => 'Indica la fecha de compra.',
            'purchased_at.date' => 'La fecha de compra no es válida.',
            'items.required' => 'Agrega al menos una línea.',
            'items.min' => 'Agrega al menos una línea.',
            'items.*.id.exists' => 'Una de las líneas no pertenece a este documento.',
            'items.*.id.distinct' => 'Hay líneas duplicadas en el documento.',
            'items.*.product_id.exists' => 'Uno de los productos no pertenece a esta tienda.',
            'items.*.quantity.numeric' => 'La cantidad debe ser numérica.',
            'items.*.quantity.min' => 'La cantidad no puede ser negativa.',
            'items.*.unit_cost.numeric' => 'El costo debe ser numérico.',
            'items.*.unit_cost.min' => 'El costo no puede ser negativo.',
            'items.*.tax_rate.numeric' => 'La tasa de impuesto debe ser numérica.',
            'items.*.tax_rate.min' => 'La tasa de impuesto no puede ser negativa.',
            'items.*.tax_rate.max' => 'La tasa de impuesto no puede superar 100.',
            'notes.max' => 'Las notas no pueden superar los 1000 caracteres.',
        ];
    }
}
