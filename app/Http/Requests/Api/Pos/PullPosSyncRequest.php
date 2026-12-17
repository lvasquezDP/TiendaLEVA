<?php

namespace App\Http\Requests\Api\Pos;

use App\Services\Pos\PosSyncService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PullPosSyncRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $resources = $this->input('resources');

        if (is_array($resources)) {
            $this->merge([
                'resources' => implode(',', array_map(static fn ($value): string => (string) $value, $resources)),
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cursor' => ['nullable', 'string', 'max:4096'],
            'resources' => [
                'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (trim((string) $value) === '') {
                        return;
                    }

                    $resources = array_values(array_filter(array_map('trim', explode(',', (string) $value))));

                    if ($resources === []) {
                        $fail('Indica al menos un recurso a sincronizar.');

                        return;
                    }

                    foreach ($resources as $resource) {
                        if (! in_array($resource, PosSyncService::RESOURCES, true)) {
                            $fail("El recurso {$resource} no es válido.");

                            return;
                        }
                    }
                },
            ],
        ];
    }
}
