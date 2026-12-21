<?php

namespace App\Http\Requests\Tenant;

use App\Tenancy\TenantAccess;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTeamMemberPosPinRequest extends FormRequest
{
    public function authorize(): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && app(TenantAccess::class)->can($this->user(), $tenant, 'team.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'pin' => ['required', 'digits:4'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pin.required' => 'El PIN POS es obligatorio.',
            'pin.digits' => 'El PIN POS debe tener exactamente 4 dígitos.',
        ];
    }
}
