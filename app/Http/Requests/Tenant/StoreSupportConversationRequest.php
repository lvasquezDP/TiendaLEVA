<?php

namespace App\Http\Requests\Tenant;

use App\Models\SupportConversation;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class StoreSupportConversationRequest extends FormRequest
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
        $maxKb = (int) config('support.max_file_size_kb', 10_240);
        $maxAttachments = (int) config('support.max_attachments', 3);

        return [
            'subject' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', Rule::in(array_keys(SupportConversation::CATEGORIES))],
            'body' => ['nullable', 'string', 'max:4000'],
            'attachments' => ['nullable', 'array', 'max:'.$maxAttachments],
            'attachments.*' => [
                'file',
                'max:'.$maxKb,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        $fail('El adjunto no es válido.');

                        return;
                    }

                    $extension = strtolower($value->getClientOriginalExtension());
                    $allowed = array_map('strtolower', (array) config('support.allowed_extensions', []));

                    if (! in_array($extension, $allowed, true)) {
                        $fail('Formato de adjunto no soportado. Usa JPG, PNG, WebP o PDF.');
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
            'subject.required' => 'Escribe un asunto para tu consulta.',
            'subject.max' => 'El asunto no puede superar 150 caracteres.',
            'category.required' => 'Selecciona una categoría.',
            'category.in' => 'La categoría no es válida.',
            'body.max' => 'El mensaje no puede superar 4000 caracteres.',
            'attachments.array' => 'Los adjuntos no son válidos.',
            'attachments.max' => 'Puedes adjuntar como máximo '.config('support.max_attachments', 3).' archivos por mensaje.',
            'attachments.*.file' => 'Uno de los adjuntos no es un archivo válido.',
            'attachments.*.max' => 'Uno de los adjuntos supera el tamaño máximo permitido.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $files = $this->file('attachments', []);
            $fileCount = is_array($files) ? count($files) : ($files !== null ? 1 : 0);

            if (trim((string) $this->input('body', '')) === '' && $fileCount === 0) {
                $validator->errors()->add('body', 'Escribe tu consulta o adjunta un archivo.');
            }
        });
    }
}
