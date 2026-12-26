<?php

namespace App\Services\Pos;

use App\Enums\CashSessionStatus;
use App\Enums\SaleStatus;
use App\Models\CashSession;
use App\Models\PosDevice;
use App\Models\PosNumberRange;
use App\Models\Product;
use App\Models\Sale;
use App\Services\Inventory\StockManager;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SaleSyncService
{
    public function __construct(
        private readonly StockManager $stockManager,
        private readonly PosCashierResolver $cashierResolver,
        private readonly PosDiscountPolicy $discountPolicy,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $sales
     * @return array<string, mixed>
     */
    public function push(PosDevice $device, array $sales): array
    {
        $results = [];

        foreach ($sales as $saleData) {
            $results[] = $this->pushSale($device, $saleData);
        }

        return [
            'api_version' => '1',
            'server_time' => now()->toIso8601String(),
            'results' => $results,
        ];
    }

    /**
     * @param  array<string, mixed>  $saleData
     * @return array<string, mixed>
     */
    private function pushSale(PosDevice $device, array $saleData): array
    {
        $uuid = Str::lower(trim((string) ($saleData['uuid'] ?? '')));
        $series = Str::upper(trim((string) ($saleData['series'] ?? '')));
        $number = (int) ($saleData['number'] ?? 0);

        $existing = Sale::query()->where('uuid', $uuid)->first();

        if ($existing !== null) {
            return $this->saleResult($existing, 'duplicate');
        }

        $errors = [];

        if ($series === '' || preg_match('/^[A-Z0-9-]{1,10}$/', $series) !== 1) {
            $errors[] = 'La serie del folio no es válida.';
        }

        if ($number < 1) {
            $errors[] = 'El número de folio no es válido.';
        }

        if ($errors !== []) {
            return $this->rejectedResult($uuid, $errors, $series !== '' ? $series : null, $number > 0 ? $number : null);
        }

        $range = PosNumberRange::query()
            ->where('pos_device_id', $device->id)
            ->where('series', $series)
            ->where('start_number', '<=', $number)
            ->where('end_number', '>=', $number)
            ->first();

        if ($range === null) {
            return $this->rejectedResult(
                $uuid,
                ["El folio {$series}-{$number} no pertenece a un rango asignado a esta terminal."],
                $series,
                $number,
            );
        }

        if (Sale::query()->where('series', $series)->where('number', $number)->exists()) {
            return $this->rejectedResult(
                $uuid,
                ["El folio {$series}-{$number} ya fue utilizado por otra venta."],
                $series,
                $number,
            );
        }

        $cashSession = null;

        if (isset($saleData['cash_session_uuid']) && trim((string) $saleData['cash_session_uuid']) !== '') {
            $cashSessionUuid = Str::lower(trim((string) $saleData['cash_session_uuid']));

            $cashSession = CashSession::query()
                ->where('uuid', $cashSessionUuid)
                ->where('pos_device_id', $device->id)
                ->first();

            if ($cashSession === null || $cashSession->status !== CashSessionStatus::Open) {
                return $this->rejectedResult(
                    $uuid,
                    ['La sesión de caja no existe, está cerrada o no pertenece a esta terminal.'],
                    $series,
                    $number,
                );
            }
        }

        $cashier = null;

        if (isset($saleData['cashier_uuid']) && trim((string) $saleData['cashier_uuid']) !== '') {
            $cashier = $this->cashierResolver->resolve((int) $device->tenant_id, $saleData['cashier_uuid']);

            if ($cashier === null) {
                return $this->rejectedResult(
                    $uuid,
                    ['El cajero no existe o no puede operar el POS en esta tienda.'],
                    $series,
                    $number,
                );
            }
        }

        $itemsInput = is_array($saleData['items'] ?? null) ? $saleData['items'] : [];
        $paymentsInput = is_array($saleData['payments'] ?? null) ? $saleData['payments'] : [];

        if ($itemsInput === []) {
            return $this->rejectedResult($uuid, ['La venta debe incluir al menos una línea.'], $series, $number);
        }

        if ($paymentsInput === []) {
            return $this->rejectedResult($uuid, ['La venta debe incluir al menos un pago.'], $series, $number);
        }

        $productUuids = [];

        foreach ($itemsInput as $itemData) {
            $productUuid = Str::lower(trim((string) ($itemData['product_uuid'] ?? '')));

            if ($productUuid === '') {
                $errors[] = 'Una de las líneas no tiene producto.';
            } else {
                $productUuids[$productUuid] = true;
            }
        }

        if ($errors !== []) {
            return $this->rejectedResult($uuid, $errors, $series, $number);
        }

        $products = Product::query()
            ->whereIn('uuid', array_keys($productUuids))
            ->with('tax')
            ->get()
            ->keyBy(fn (Product $product): string => Str::lower($product->uuid));

        $missing = array_values(array_diff(array_keys($productUuids), $products->keys()->all()));

        if ($missing !== []) {
            foreach ($missing as $productUuid) {
                $errors[] = "El producto {$productUuid} no existe en esta tienda.";
            }

            return $this->rejectedResult($uuid, $errors, $series, $number);
        }

        $items = [];
        $subtotal = 0.0;
        $discountTotal = 0.0;
        $taxTotal = 0.0;
        $total = 0.0;

        foreach ($itemsInput as $index => $itemData) {
            $productUuid = Str::lower(trim((string) ($itemData['product_uuid'] ?? '')));
            $product = $products->get($productUuid);
            $quantity = round((float) ($itemData['quantity'] ?? 0), 3);
            $unitPrice = round((float) ($itemData['unit_price'] ?? 0), 2);

            if ($quantity <= 0) {
                $errors[] = 'La cantidad de la línea '.($index + 1).' debe ser mayor que cero.';

                continue;
            }

            if ($unitPrice < 0) {
                $errors[] = 'El precio unitario de la línea '.($index + 1).' no puede ser negativo.';

                continue;
            }

            $taxRate = array_key_exists('tax_rate', $itemData) && $itemData['tax_rate'] !== null
                ? (float) $itemData['tax_rate']
                : (float) ($product->tax?->rate ?? 0);

            $taxRate = max(0.0, min(100.0, $taxRate));

            $taxIncluded = array_key_exists('tax_included', $itemData) && $itemData['tax_included'] !== null
                ? (bool) $itemData['tax_included']
                : (bool) ($product->tax?->is_included ?? false);

            $grossBase = round($quantity * $unitPrice, 2);
            $discountType = array_key_exists('discount_type', $itemData) && $itemData['discount_type'] !== null
                ? Str::lower(trim((string) $itemData['discount_type']))
                : null;
            $discountValue = array_key_exists('discount_value', $itemData) && $itemData['discount_value'] !== null
                ? round((float) $itemData['discount_value'], 2)
                : 0.0;
            $discountError = null;

            if ($discountValue < 0) {
                $discountError = 'El descuento de la línea '.($index + 1).' no puede ser negativo.';
            } elseif ($discountType !== null && ! in_array($discountType, ['percent', 'amount'], true)) {
                $discountError = 'El tipo de descuento de la línea '.($index + 1).' no es válido.';
            } elseif ($discountType === null && $discountValue > 0) {
                $discountError = 'La línea '.($index + 1).' tiene descuento sin tipo válido.';
            } elseif ($discountType === 'percent' && $discountValue > 100) {
                $discountError = 'El descuento porcentual de la línea '.($index + 1).' no puede superar 100%.';
            } elseif ($discountType === 'amount' && $discountValue > $grossBase + 0.0001) {
                $discountError = 'El descuento de la línea '.($index + 1).' no puede superar su importe.';
            }

            if ($discountError !== null) {
                $errors[] = $discountError;

                continue;
            }

            $discountAmount = 0.0;

            if ($discountType === 'percent') {
                $discountAmount = round($grossBase * ($discountValue / 100), 2);
            } elseif ($discountType === 'amount') {
                $discountAmount = round(min($discountValue, $grossBase), 2);
            }

            if ($discountAmount > 0) {
                $policyError = $this->discountPolicy->discountError($cashier, $grossBase, $discountAmount, $index + 1);

                if ($policyError !== null) {
                    $errors[] = $policyError;

                    continue;
                }
            }

            $discountReason = isset($itemData['discount_reason']) && trim((string) $itemData['discount_reason']) !== ''
                ? mb_substr(trim((string) $itemData['discount_reason']), 0, 120)
                : null;
            $lineBase = round($grossBase - $discountAmount, 2);

            if ($taxIncluded) {
                $lineSubtotal = round($lineBase / (1 + ($taxRate / 100)), 2);
                $lineTax = round($lineBase - $lineSubtotal, 2);
                $lineTotal = round($lineSubtotal + $lineTax, 2);
            } else {
                $lineSubtotal = $lineBase;
                $lineTax = round($lineSubtotal * ($taxRate / 100), 2);
                $lineTotal = round($lineSubtotal + $lineTax, 2);
            }

            $subtotal += $lineSubtotal;
            $discountTotal += $discountAmount;
            $taxTotal += $lineTax;
            $total += $lineTotal;

            $items[] = [
                'tenant_id' => $device->tenant_id,
                'product_id' => $product->id,
                'product_uuid' => $product->uuid,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'quantity' => number_format($quantity, 3, '.', ''),
                'unit_price' => number_format($unitPrice, 2, '.', ''),
                'unit_cost' => number_format((float) $product->cost, 2, '.', ''),
                'discount_type' => $discountAmount > 0 ? $discountType : null,
                'discount_value' => number_format($discountAmount > 0 ? $discountValue : 0, 2, '.', ''),
                'discount_amount' => number_format($discountAmount, 2, '.', ''),
                'discount_reason' => $discountAmount > 0 ? $discountReason : null,
                'tax_rate' => number_format($taxRate, 2, '.', ''),
                'tax_included' => $taxIncluded,
                'line_subtotal' => number_format($lineSubtotal, 2, '.', ''),
                'line_tax' => number_format($lineTax, 2, '.', ''),
                'line_total' => number_format($lineTotal, 2, '.', ''),
            ];
        }

        if ($errors !== []) {
            return $this->rejectedResult($uuid, $errors, $series, $number);
        }

        $subtotal = round($subtotal, 2);
        $discountTotal = round($discountTotal, 2);
        $taxTotal = round($taxTotal, 2);
        $linesTotal = round($total, 2);
        $adjustmentInput = $saleData['adjustment_amount'] ?? 0;

        if ($adjustmentInput === null || $adjustmentInput === '') {
            $adjustmentInput = 0;
        }

        if (! is_numeric($adjustmentInput)) {
            return $this->rejectedResult($uuid, ['El ajuste a la cuenta debe ser un número válido.'], $series, $number);
        }

        $adjustmentAmount = round((float) $adjustmentInput, 2);

        if ($adjustmentAmount < 0) {
            $adjustmentError = $this->discountPolicy->accountAdjustmentError($cashier, $linesTotal, $adjustmentAmount);

            if ($adjustmentError !== null) {
                return $this->rejectedResult($uuid, [$adjustmentError], $series, $number);
            }
        }

        $total = round($linesTotal + $adjustmentAmount, 2);

        if ($total < 0) {
            return $this->rejectedResult($uuid, ['El ajuste no puede dejar el total de la venta en negativo.'], $series, $number);
        }

        $adjustmentReason = null;

        if (abs($adjustmentAmount) > 0.0001 && isset($saleData['adjustment_reason']) && trim((string) $saleData['adjustment_reason']) !== '') {
            $adjustmentReason = mb_substr(trim((string) $saleData['adjustment_reason']), 0, 120);
        }

        $tipInput = $saleData['tip_amount'] ?? 0;

        if (! is_numeric($tipInput) || (float) $tipInput < 0) {
            return $this->rejectedResult($uuid, ['La propina debe ser un número mayor o igual a cero.'], $series, $number);
        }

        $tipAmount = round((float) $tipInput, 2);
        $payableTotal = round($total + $tipAmount, 2);

        $reviewReasons = [];
        $clientTotals = $saleData['totals'] ?? null;

        if (is_array($clientTotals)) {
            foreach (['subtotal' => $subtotal, 'tax_total' => $taxTotal, 'total' => $total] as $field => $serverValue) {
                if (array_key_exists($field, $clientTotals) && $clientTotals[$field] !== null && is_numeric($clientTotals[$field])) {
                    $clientValue = round((float) $clientTotals[$field], 2);

                    if (abs($clientValue - $serverValue) > 0.01) {
                        $reviewReasons[] = [
                            'type' => 'totals_mismatch',
                            'field' => $field,
                            'client' => number_format($clientValue, 2, '.', ''),
                            'server' => number_format($serverValue, 2, '.', ''),
                        ];
                    }
                }
            }
        }

        $payments = [];
        $paymentSum = 0.0;

        foreach ($paymentsInput as $index => $paymentData) {
            $method = trim((string) ($paymentData['method'] ?? ''));
            $amount = round((float) ($paymentData['amount'] ?? 0), 2);

            if ($method === '') {
                $errors[] = 'El método de pago de la fila '.($index + 1).' es obligatorio.';

                continue;
            }

            if ($amount < 0) {
                $errors[] = 'El monto de pago de la fila '.($index + 1).' no puede ser negativo.';

                continue;
            }

            $paymentSum += $amount;
            $reference = isset($paymentData['reference']) ? trim((string) $paymentData['reference']) : '';

            $payments[] = [
                'tenant_id' => $device->tenant_id,
                'method' => mb_substr($method, 0, 30),
                'amount' => number_format($amount, 2, '.', ''),
                'reference' => $reference !== '' ? mb_substr($reference, 0, 120) : null,
            ];
        }

        if ($errors !== []) {
            return $this->rejectedResult($uuid, $errors, $series, $number);
        }

        $paymentSum = round($paymentSum, 2);

        if (abs($paymentSum - $payableTotal) > 0.01) {
            $reviewReasons[] = [
                'type' => 'payments_mismatch',
                'client' => number_format($paymentSum, 2, '.', ''),
                'server' => number_format($payableTotal, 2, '.', ''),
            ];
        }

        try {
            $soldAtInput = $saleData['sold_at'] ?? $saleData['created_at'] ?? null;
            $soldAt = $soldAtInput !== null
                ? Carbon::parse((string) $soldAtInput)->setTimezone((string) config('app.timezone', 'UTC'))
                : now();
        } catch (Throwable) {
            return $this->rejectedResult($uuid, ['La fecha de venta no es válida.'], $series, $number);
        }

        $notes = isset($saleData['notes']) && trim((string) $saleData['notes']) !== ''
            ? mb_substr(trim((string) $saleData['notes']), 0, 1000)
            : null;

        try {
            /** @var Sale $sale */
            $sale = DB::transaction(function () use (
                $device,
                $uuid,
                $range,
                $cashSession,
                $cashier,
                $series,
                $number,
                $subtotal,
                $discountTotal,
                $taxTotal,
                $total,
                $tipAmount,
                $adjustmentAmount,
                $adjustmentReason,
                $soldAt,
                $notes,
                $items,
                $payments,
                $reviewReasons,
            ): Sale {
                $sale = Sale::query()->create([
                    'tenant_id' => $device->tenant_id,
                    'uuid' => $uuid,
                    'branch_id' => $device->branch_id,
                    'warehouse_id' => $device->warehouse_id,
                    'pos_device_id' => $device->id,
                    'cash_session_id' => $cashSession?->id,
                    'cashier_membership_id' => $cashier?->id,
                    'cashier_uuid' => $cashier?->uuid,
                    'cashier_name' => $cashier?->user?->name,
                    'pos_number_range_id' => $range->id,
                    'series' => $series,
                    'number' => $number,
                    'status' => SaleStatus::Accepted,
                    'subtotal' => number_format($subtotal, 2, '.', ''),
                    'discount_total' => number_format($discountTotal, 2, '.', ''),
                    'tax_total' => number_format($taxTotal, 2, '.', ''),
                    'total' => number_format($total, 2, '.', ''),
                    'tip_amount' => number_format($tipAmount, 2, '.', ''),
                    'adjustment_amount' => number_format($adjustmentAmount, 2, '.', ''),
                    'adjustment_reason' => $adjustmentReason,
                    'sold_at' => $soldAt,
                    'synced_at' => now(),
                    'review_reasons' => null,
                    'notes' => $notes,
                ]);

                foreach ($items as $item) {
                    $sale->items()->create($item);
                }

                foreach ($payments as $payment) {
                    $sale->payments()->create($payment);
                }

                $stockConflicts = $this->stockManager->recordSale($sale, null);
                $reasons = array_merge($reviewReasons, $stockConflicts);

                if ($reasons !== []) {
                    $sale->update([
                        'status' => SaleStatus::NeedsReview,
                        'review_reasons' => $reasons,
                    ]);
                }

                return $sale->fresh(['items', 'payments']);
            });
        } catch (ValidationException $exception) {
            $messages = collect($exception->errors())->flatten()->values()->all();

            return $this->rejectedResult($uuid, $messages, $series, $number);
        } catch (Throwable $exception) {
            report($exception);

            return $this->rejectedResult(
                $uuid,
                ['No se pudo registrar la venta en el servidor.'],
                $series,
                $number,
            );
        }

        $status = $sale->status === SaleStatus::NeedsReview ? 'needs_review' : 'accepted';

        return $this->saleResult($sale, $status);
    }

    /**
     * @return array<string, mixed>
     */
    private function saleResult(Sale $sale, string $status): array
    {
        return [
            'uuid' => $sale->uuid,
            'status' => $status,
            'series' => $sale->series,
            'number' => (int) $sale->number,
            'folio' => $sale->folio(),
            'sale_status' => $sale->status->value,
            'cashier_uuid' => $sale->cashier_uuid,
            'cashier_name' => $sale->cashier_name,
            'discount_total' => (string) $sale->discount_total,
            'tip_amount' => (string) $sale->tip_amount,
            'adjustment_amount' => (string) $sale->adjustment_amount,
            'adjustment_reason' => $sale->adjustment_reason,
            'totals' => [
                'subtotal' => (string) $sale->subtotal,
                'tax_total' => (string) $sale->tax_total,
                'total' => (string) $sale->total,
            ],
            'review_reasons' => $sale->review_reasons ?? [],
            'errors' => [],
        ];
    }

    /**
     * @param  array<int, string>  $errors
     * @return array<string, mixed>
     */
    private function rejectedResult(string $uuid, array $errors, ?string $series = null, ?int $number = null): array
    {
        return [
            'uuid' => $uuid,
            'status' => 'rejected',
            'series' => $series,
            'number' => $number,
            'folio' => $series !== null && $number !== null ? $series.'-'.$number : null,
            'sale_status' => null,
            'totals' => null,
            'adjustment_amount' => null,
            'adjustment_reason' => null,
            'review_reasons' => [],
            'errors' => $errors,
        ];
    }
}
