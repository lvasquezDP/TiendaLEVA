<?php

namespace App\Http\Requests\Tenant;

use App\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaxRequest extends FormRequest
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
        $tax = $this->route('tax');

        return [
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('taxes', 'name')->where('tenant_id', $tenantId)->ignore($tax),
            ],
            'rate' => ['required', 'numeric', 'between:0,100'],
            'is_included' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre del impuesto es obligatorio.',
            'name.max' => 'El nombre no puede superar los 120 caracteres.',
            'name.unique' => 'Ese impuesto ya existe en esta tienda.',
            'rate.required' => 'La tasa es obligatoria.',
            'rate.numeric' => 'La tasa debe ser numérica.',
            'rate.between' => 'La tasa debe estar entre 0 y 100.',
        ];
    }
}
