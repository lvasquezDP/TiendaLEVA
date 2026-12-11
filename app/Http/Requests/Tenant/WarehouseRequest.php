<?php

namespace App\Http\Requests\Tenant;

use App\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WarehouseRequest extends FormRequest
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
        $warehouse = $this->route('warehouse');

        return [
            'branch_id' => [
                'required',
                'integer',
                Rule::exists('branches', 'id')->where('tenant_id', $tenantId),
            ],
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('warehouses', 'name')
                    ->where('branch_id', $this->input('branch_id'))
                    ->ignore($warehouse),
            ],
            'code' => [
                'nullable',
                'string',
                'max:40',
                Rule::unique('warehouses', 'code')
                    ->where('tenant_id', $tenantId)
                    ->ignore($warehouse),
            ],
            'is_default' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_id.required' => 'Selecciona una sucursal.',
            'branch_id.exists' => 'La sucursal no pertenece a esta tienda.',
            'name.required' => 'El nombre del almacén es obligatorio.',
            'name.max' => 'El nombre no puede superar los 120 caracteres.',
            'name.unique' => 'Ese almacén ya existe en la sucursal.',
            'code.max' => 'El código no puede superar los 40 caracteres.',
            'code.unique' => 'Ese código de almacén ya existe en esta tienda.',
        ];
    }
}
