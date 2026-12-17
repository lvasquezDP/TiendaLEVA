<?php

namespace App\Enums;

enum SaleStatus: string
{
    case Accepted = 'accepted';
    case NeedsReview = 'needs_review';

    public function label(): string
    {
        return match ($this) {
            self::Accepted => 'Aceptada',
            self::NeedsReview => 'Requiere revisión',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (SaleStatus $status): array => [$status->value => $status->label()])
            ->all();
    }
}
