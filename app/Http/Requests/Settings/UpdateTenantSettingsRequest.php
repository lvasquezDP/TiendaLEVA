<?php

namespace App\Http\Requests\Settings;

use App\Models\Tenant;
use DateTimeZone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTenantSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $tenant = $this->route('tenant');

        return $tenant instanceof Tenant
            && ($this->user()?->can('update', $tenant) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'currency' => ['required', 'string', Rule::in(array_keys(config('tenancy.currencies', [])))],
            'timezone' => ['required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'receipt_footer' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre de la tienda es obligatorio.',
            'name.max' => 'El nombre no puede superar los 255 caracteres.',
            'currency.required' => 'La moneda es obligatoria.',
            'currency.in' => 'Selecciona una moneda válida.',
            'timezone.required' => 'La zona horaria es obligatoria.',
            'timezone.in' => 'Selecciona una zona horaria válida.',
            'receipt_footer.max' => 'El pie del ticket no puede superar los 255 caracteres.',
        ];
    }
}
