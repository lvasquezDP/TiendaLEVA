<?php

namespace App\Http\Requests\Tenant;

use App\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SupplierRequest extends FormRequest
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
        $supplier = $this->route('supplier');

        return [
            'name' => [
                'required',
                'string',
                'max:160',
                Rule::unique('suppliers', 'name')->where('tenant_id', $tenantId)->ignore($supplier),
            ],
            'document' => [
                'nullable',
                'string',
                'max:80',
                Rule::unique('suppliers', 'document')->where('tenant_id', $tenantId)->ignore($supplier),
            ],
            'contact_name' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre del proveedor es obligatorio.',
            'name.max' => 'El nombre no puede superar los 160 caracteres.',
            'name.unique' => 'Ese proveedor ya existe en esta tienda.',
            'document.max' => 'El documento no puede superar los 80 caracteres.',
            'document.unique' => 'Ese documento ya está registrado en esta tienda.',
            'contact_name.max' => 'El contacto no puede superar los 160 caracteres.',
            'email.email' => 'Ingresa un correo válido.',
            'email.max' => 'El correo no puede superar los 160 caracteres.',
            'phone.max' => 'El teléfono no puede superar los 40 caracteres.',
            'address.max' => 'La dirección no puede superar los 255 caracteres.',
            'notes.max' => 'Las notas no pueden superar los 1000 caracteres.',
        ];
    }
}
