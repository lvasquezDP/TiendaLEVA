<?php

namespace App\Services\Purchasing;

use App\Enums\PurchaseStatus;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchasePaymentManager
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function register(Purchase $purchase, User $actor, array $data): PurchasePayment
    {
        return DB::transaction(function () use ($purchase, $actor, $data): PurchasePayment {
            $locked = Purchase::query()
                ->whereKey($purchase->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== PurchaseStatus::Received) {
                throw ValidationException::withMessages([
                    'amount' => 'Solo se pueden registrar pagos en compras recibidas.',
                ]);
            }

            $amount = round((float) ($data['amount'] ?? 0), 2);

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'El monto del pago debe ser mayor que cero.',
                ]);
            }

            $paid = round((float) PurchasePayment::query()
                ->where('purchase_id', $locked->id)
                ->sum('amount'), 2);
            $balance = round((float) $locked->total - $paid, 2);

            if ($amount > $balance + 0.0001) {
                throw ValidationException::withMessages([
                    'amount' => 'El pago no puede superar el saldo pendiente ('.number_format(max(0, $balance), 2, '.', '').').',
                ]);
            }

            $notes = isset($data['notes']) && trim((string) $data['notes']) !== ''
                ? mb_substr(trim((string) $data['notes']), 0, 1000)
                : null;
            $reference = isset($data['reference']) && trim((string) $data['reference']) !== ''
                ? mb_substr(trim((string) $data['reference']), 0, 120)
                : null;

            return PurchasePayment::query()->create([
                'tenant_id' => $locked->tenant_id,
                'purchase_id' => $locked->id,
                'amount' => number_format($amount, 2, '.', ''),
                'method' => strtolower(trim((string) $data['method'])),
                'reference' => $reference,
                'notes' => $notes,
                'paid_at' => (string) $data['paid_at'],
                'created_by' => $actor->id,
                'created_by_name' => $actor->name,
            ]);
        });
    }
}
