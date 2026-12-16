<?php

namespace App\Enums;

enum SupplierDocumentStatus: string
{
    case Uploaded = 'uploaded';
    case Processing = 'processing';
    case Review = 'review';
    case Confirmed = 'confirmed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Uploaded => 'Subida',
            self::Processing => 'Procesando',
            self::Review => 'En revisión',
            self::Confirmed => 'Confirmada',
            self::Failed => 'Error',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Uploaded => 'gray',
            self::Processing => 'info',
            self::Review => 'warning',
            self::Confirmed => 'success',
            self::Failed => 'danger',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $status): array => [$status->value => $status->label()])
            ->all();
    }
}
