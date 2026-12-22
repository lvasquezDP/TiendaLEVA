<?php

namespace App\Enums;

enum SupportConversationStatus: string
{
    case Ai = 'ai';
    case Open = 'open';
    case Pending = 'pending';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Ai => 'Asistente IA',
            self::Open => 'Requiere soporte',
            self::Pending => 'Pendiente de tienda',
            self::Closed => 'Cerrado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Ai => 'info',
            self::Open => 'warning',
            self::Pending => 'primary',
            self::Closed => 'gray',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Open->value => self::Open->label(),
            self::Pending->value => self::Pending->label(),
            self::Closed->value => self::Closed->label(),
        ];
    }
}
