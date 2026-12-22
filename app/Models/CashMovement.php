<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashMovement extends Model
{
    use BelongsToTenant;

    public const TYPE_WITHDRAWAL = 'withdrawal';

    public const TYPE_DEPOSIT = 'deposit';

    public const TYPE_ADJUSTMENT = 'adjustment';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'uuid',
        'cash_session_id',
        'type',
        'amount',
        'reason',
        'cashier_membership_id',
        'cashier_uuid',
        'cashier_name',
        'occurred_at',
        'synced_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'occurred_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'cashier_membership_id');
    }

    /**
     * Efecto firmado sobre el efectivo esperado de la sesión. Los retiros se
     * guardan con monto positivo y restan; los depósitos suman; los ajustes
     * usan el signo del monto capturado.
     */
    public function effectAmount(): float
    {
        $amount = round((float) $this->amount, 2);

        return match ($this->type) {
            self::TYPE_WITHDRAWAL => round(-abs($amount), 2),
            self::TYPE_DEPOSIT => round(abs($amount), 2),
            self::TYPE_ADJUSTMENT => $amount,
            default => 0.0,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            self::TYPE_WITHDRAWAL => 'Retiro',
            self::TYPE_DEPOSIT => 'Depósito',
            self::TYPE_ADJUSTMENT => 'Ajuste',
        ];
    }

    public static function typeLabel(string $type): string
    {
        return self::typeLabels()[$type] ?? $type;
    }
}
