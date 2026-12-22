<?php

namespace App\Http\Requests\Tenant;

use App\Models\ReportSchedule;
use App\Services\Reports\ReportScheduleService;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveReportScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $recipients = $this->input('recipients');

        if (is_array($recipients)) {
            $this->merge([
                'recipients' => array_values(array_unique(array_filter(
                    array_map(fn ($email): string => is_string($email) ? strtolower(trim($email)) : '', $recipients),
                    fn (string $email): bool => $email !== '',
                ))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->id();
        $customContent = $this->input('content_mode') === ReportSchedule::MODE_CUSTOM;

        return [
            'name' => ['required', 'string', 'max:100'],
            'enabled' => ['sometimes', 'boolean'],
            'frequency' => ['required', 'string', Rule::in(ReportSchedule::FREQUENCIES)],
            'weekday' => ['nullable', 'required_if:frequency,weekly', 'integer', 'between:1,7'],
            'day_of_month' => ['nullable', 'required_if:frequency,monthly', 'integer', 'between:1,28'],
            'send_time' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
            'include_owners' => ['sometimes', 'boolean'],
            'recipients' => ['nullable', 'array', 'max:20'],
            'recipients.*' => ['email', 'max:255', 'distinct'],
            'content_mode' => ['required', 'string', Rule::in([ReportSchedule::MODE_ALL, ReportSchedule::MODE_CUSTOM])],
            'sections' => $customContent ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
            'sections.*' => ['string', Rule::in(array_keys(ReportScheduleService::SECTION_LABELS))],
            'formats' => ['required', 'array', 'min:1'],
            'formats.*' => ['string', 'distinct', Rule::in(['csv', 'xls'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Indica un nombre para el reporte programado.',
            'name.max' => 'El nombre no puede superar 100 caracteres.',
            'frequency.required' => 'Selecciona la frecuencia del envío.',
            'frequency.in' => 'La frecuencia no es válida.',
            'weekday.required_if' => 'Selecciona el día de la semana para el envío semanal.',
            'weekday.between' => 'El día de la semana no es válido.',
            'day_of_month.required_if' => 'Selecciona el día del mes para el envío mensual.',
            'day_of_month.between' => 'El día del mes debe estar entre 1 y 28.',
            'send_time.required' => 'Indica la hora de envío.',
            'send_time.regex' => 'La hora de envío debe tener formato HH:MM.',
            'branch_id.exists' => 'La sucursal no pertenece a esta tienda.',
            'recipients.array' => 'Los destinatarios deben ser una lista de correos.',
            'recipients.max' => 'Puedes agregar como máximo 20 correos adicionales.',
            'recipients.*.email' => 'Uno de los correos no tiene un formato válido.',
            'recipients.*.distinct' => 'No repitas el mismo correo en la lista.',
            'content_mode.required' => 'Selecciona el contenido del reporte.',
            'content_mode.in' => 'El tipo de contenido no es válido.',
            'sections.required' => 'Selecciona al menos una sección para el reporte personalizado.',
            'sections.required_if' => 'Selecciona al menos una sección para el reporte personalizado.',
            'sections.array' => 'Las secciones deben ser una lista válida.',
            'sections.min' => 'Selecciona al menos una sección para el reporte personalizado.',
            'sections.*.in' => 'Una de las secciones no es válida.',
            'formats.required' => 'Selecciona al menos un formato de exportación.',
            'formats.min' => 'Selecciona al menos un formato de exportación.',
            'formats.*.in' => 'El formato seleccionado no es válido.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $enabled = $this->boolean('enabled');
            $includeOwners = $this->boolean('include_owners');
            $recipients = $this->input('recipients', []);

            if ($enabled && ! $includeOwners && (! is_array($recipients) || $recipients === [])) {
                $validator->errors()->add(
                    'recipients',
                    'Agrega al menos un correo adicional o activa el envío a dueños.',
                );
            }
        });
    }
}
