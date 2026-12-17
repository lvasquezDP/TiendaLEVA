<?php

namespace App\Http\Requests\Tenant;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StoreSupplierDocumentRequest extends FormRequest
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
        $maxKb = (int) config('purchasing.max_file_size_kb', 10_240);

        return [
            'file' => [
                'required',
                'file',
                'max:'.$maxKb,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        $fail('Selecciona el archivo de la factura.');

                        return;
                    }

                    $extension = strtolower($value->getClientOriginalExtension());

                    if (! in_array($extension, ['xml', 'pdf', 'jpg', 'jpeg', 'png', 'webp'], true)) {
                        $fail('Formato no soportado. Sube un XML CFDI, un PDF o una foto (JPG, PNG o WebP).');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Selecciona el archivo de la factura.',
            'file.file' => 'El archivo de la factura no es válido.',
            'file.max' => 'El archivo supera el tamaño máximo permitido.',
        ];
    }
}
