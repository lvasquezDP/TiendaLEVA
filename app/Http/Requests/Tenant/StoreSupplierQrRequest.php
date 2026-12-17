<?php

namespace App\Http\Requests\Tenant;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StoreSupplierQrRequest extends FormRequest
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
            'qr_file' => [
                'required',
                'file',
                'max:'.$maxKb,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! (bool) config('purchasing.qr.enabled', true)) {
                        $fail('La lectura de QR está deshabilitada en este entorno.');

                        return;
                    }

                    if (! $value instanceof UploadedFile) {
                        $fail('Selecciona una foto del código QR.');

                        return;
                    }

                    $extension = strtolower($value->getClientOriginalExtension());

                    if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                        $fail('Formato no soportado. Sube una foto del QR en JPG, PNG o WebP.');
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
            'qr_file.required' => 'Selecciona una foto del código QR.',
            'qr_file.file' => 'El archivo del QR no es válido.',
            'qr_file.max' => 'El archivo supera el tamaño máximo permitido.',
        ];
    }
}
