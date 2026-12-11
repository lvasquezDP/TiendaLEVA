<?php

namespace App\Http\Requests\Auth;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;

class RegisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize the slug before validating it.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'store_slug' => Str::slug(
                (string) ($this->input('store_slug') ?: $this->input('store_name'))
            ),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'store_name' => ['required', 'string', 'max:255'],
            'store_slug' => [
                'required',
                'string',
                'min:3',
                'max:40',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique(Tenant::class, 'slug'),
                Rule::notIn(config('tenancy.reserved_slugs', [])),
            ],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ];
    }

    /**
     * Get the validation messages for the request.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio.',
            'name.max' => 'El nombre no puede superar los 255 caracteres.',
            'store_name.required' => 'El nombre de la tienda es obligatorio.',
            'store_name.max' => 'El nombre de la tienda no puede superar los 255 caracteres.',
            'store_slug.required' => 'El subdominio es obligatorio.',
            'store_slug.min' => 'El subdominio debe tener al menos 3 caracteres.',
            'store_slug.max' => 'El subdominio no puede superar los 40 caracteres.',
            'store_slug.regex' => 'Usa solo minúsculas, números y guiones, sin empezar ni terminar con guion.',
            'store_slug.unique' => 'Ese subdominio ya está en uso.',
            'store_slug.not_in' => 'Ese subdominio está reservado. Elige otro.',
            'email.required' => 'El correo es obligatorio.',
            'email.email' => 'Ingresa un correo válido.',
            'email.unique' => 'Ya existe una cuenta con ese correo.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
        ];
    }
}
