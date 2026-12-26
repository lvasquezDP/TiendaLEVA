<?php

namespace App\Services\Pos;

use App\Enums\MembershipRole;
use App\Models\Membership;

class PosDiscountPolicy
{
    public function cashierLimitPercent(): float
    {
        return round(max(0.0, min(100.0, (float) config('pos.cashier_discount_limit_percent', 10))), 2);
    }

    public function unlimited(?Membership $cashier): bool
    {
        return in_array($cashier?->roleEnum(), [MembershipRole::Owner, MembershipRole::Admin], true);
    }

    /**
     * @return array{cashier_limit_percent: string}
     */
    public function info(): array
    {
        return [
            'cashier_limit_percent' => number_format($this->cashierLimitPercent(), 2, '.', ''),
        ];
    }

    public function discountError(?Membership $cashier, float $grossBase, float $discountAmount, int $lineNumber): ?string
    {
        if ($discountAmount <= 0) {
            return null;
        }

        if ($cashier === null) {
            return 'Las ventas con descuento requieren un cajero identificado.';
        }

        if ($this->unlimited($cashier)) {
            return null;
        }

        $effectivePercent = $grossBase > 0 ? ($discountAmount / $grossBase) * 100 : 0;

        if ($effectivePercent > $this->cashierLimitPercent() + 0.0001) {
            return 'El descuento de la línea '.$lineNumber.' supera el límite permitido para el cajero ('
                .number_format($this->cashierLimitPercent(), 2, '.', '').'%).';
        }

        return null;
    }

    /**
     * Ajuste negativo a la cuenta: se evalúa como porcentaje del total de las
     * líneas antes del ajuste. Requiere cajero identificado y respeta el mismo
     * límite que los descuentos por línea; owner/admin no tienen límite.
     */
    public function accountAdjustmentError(?Membership $cashier, float $baseAmount, float $adjustmentAmount): ?string
    {
        if ($adjustmentAmount >= 0) {
            return null;
        }

        if ($cashier === null) {
            return 'Los ajustes negativos a la cuenta requieren un cajero identificado.';
        }

        if ($this->unlimited($cashier)) {
            return null;
        }

        $discount = abs($adjustmentAmount);
        $effectivePercent = $baseAmount > 0 ? ($discount / $baseAmount) * 100 : 0;

        if ($effectivePercent > $this->cashierLimitPercent() + 0.0001) {
            return 'El ajuste negativo a la cuenta supera el límite permitido para el cajero ('
                .number_format($this->cashierLimitPercent(), 2, '.', '').'%).';
        }

        return null;
    }
}
