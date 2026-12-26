<?php

namespace App\Filament\Resources\Tenants\Pages;

use App\Filament\Resources\Tenants\TenantResource;
use App\Models\Plan;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditTenant extends EditRecord
{
    protected static string $resource = TenantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $overrides = is_array($this->record->limit_overrides) ? $this->record->limit_overrides : [];
        $form = [];

        foreach (array_keys(Plan::LIMITS) as $key) {
            $override = is_array($overrides[$key] ?? null) ? $overrides[$key] : null;
            $form[$key] = [
                'enabled' => $override !== null,
                'value' => $override['value'] ?? null,
                'reason' => $override['reason'] ?? '',
                'audit' => $this->auditText($override),
            ];
        }

        $data['limit_overrides_form'] = $form;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $raw = is_array($data['limit_overrides_form'] ?? null) ? $data['limit_overrides_form'] : [];
        unset($data['limit_overrides_form']);

        $existing = is_array($this->record->limit_overrides) ? $this->record->limit_overrides : [];
        $normalized = [];
        $user = auth()->user();

        foreach (array_keys(Plan::LIMITS) as $key) {
            $entry = is_array($raw[$key] ?? null) ? $raw[$key] : [];

            if (empty($entry['enabled'])) {
                continue;
            }

            $rawValue = $entry['value'] ?? null;
            $value = $rawValue === null || $rawValue === '' ? null : max(0, (int) $rawValue);
            $reason = trim((string) ($entry['reason'] ?? ''));
            $previous = is_array($existing[$key] ?? null) ? $existing[$key] : null;

            if ($previous !== null && $this->sameOverride($previous, $value, $reason)) {
                $normalized[$key] = $previous;

                continue;
            }

            $normalized[$key] = [
                'value' => $value,
                'reason' => $reason,
                'updated_by_id' => $user?->id,
                'updated_by_name' => $user?->name,
                'updated_at' => now()->toIso8601String(),
            ];
        }

        $data['limit_overrides'] = $normalized === [] ? null : $normalized;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $previous
     */
    private function sameOverride(array $previous, ?int $value, string $reason): bool
    {
        $previousValue = $previous['value'] ?? null;
        $previousValue = $previousValue === null || $previousValue === '' ? null : (int) $previousValue;

        return $previousValue === $value && trim((string) ($previous['reason'] ?? '')) === $reason;
    }

    /**
     * @param  array<string, mixed>|null  $override
     */
    private function auditText(?array $override): string
    {
        if ($override === null) {
            return 'Sin personalizar: se usa el valor del paquete.';
        }

        $value = $override['value'] ?? null;
        $valueLabel = $value === null || $value === '' ? 'Ilimitado' : (string) (int) $value;
        $by = (string) ($override['updated_by_name'] ?? 'Administrador');
        $at = (string) ($override['updated_at'] ?? '');
        $reason = (string) ($override['reason'] ?? '');

        return "Valor: {$valueLabel} · Registrado por {$by}".($at !== '' ? " el {$at}" : '').($reason !== '' ? " · Motivo: {$reason}" : '');
    }
}
