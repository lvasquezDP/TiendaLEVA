<?php

namespace App\Http\Requests\Tenant;

use App\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PosDeviceRequest extends FormRequest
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

        return [
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('pos_devices', 'name')->where('tenant_id', $tenantId),
            ],
            'branch_id' => [
                'required',
                'integer',
                Rule::exists('branches', 'id')->where('tenant_id', $tenantId),
            ],
            'warehouse_id' => [
                'required',
                'integer',
                Rule::exists('warehouses', 'id')
                    ->where('tenant_id', $tenantId)
                    ->where('branch_id', $this->input('branch_id')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre de la terminal es obligatorio.',
            'name.max' => 'El nombre no puede superar los 120 caracteres.',
            'name.unique' => 'Ya existe una terminal con ese nombre en esta tienda.',
            'branch_id.required' => 'Selecciona una sucursal.',
            'branch_id.exists' => 'La sucursal no pertenece a esta tienda.',
            'warehouse_id.required' => 'Selecciona un almacén.',
            'warehouse_id.exists' => 'El almacén no pertenece a la sucursal seleccionada.',
        ];
    }
}
