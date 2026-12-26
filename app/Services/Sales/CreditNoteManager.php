<?php

namespace App\Services\Sales;

use App\Enums\CashSessionStatus;
use App\Enums\MembershipRole;
use App\Models\CashSession;
use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\Membership;
use App\Models\PosDevice;
use App\Models\PosNumberSequence;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\Inventory\StockManager;
use App\Services\Pos\PosCashierResolver;
use App\Tenancy\TenantAccess;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CreditNoteManager
{
    public function __construct(
        private readonly StockManager $stockManager,
        private readonly TenantAccess $access,
        private readonly PosCashierResolver $cashierResolver,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createFromBackoffice(Sale $sale, User $actor, array $data): CreditNote
    {
        $tenant = app(TenantContext::class)->get();

        abort_if($tenant === null || (int) $sale->tenant_id !== (int) $tenant->id, 404);

        $lines = $this->linesFromBackoffice($data['items'] ?? []);
        $membership = $this->access->membershipFor($actor, $tenant);
        $canOverride = $this->access->can($actor, $tenant, 'returns.refund_override');

        return $this->createReturn(
            sale: $sale,
            lines: $lines,
            refundMethod: Str::lower(trim((string) ($data['refund_method'] ?? ''))),
            uuid: (string) Str::uuid(),
            returnedAt: now(),
            notes: $data['notes'] ?? null,
            source: 'backoffice',
            actor: $actor,
            cashier: $membership,
            cashSession: null,
            canOverride: $canOverride,
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $returns
     * @return array<string, mixed>
     */
    public function pushFromPos(PosDevice $device, array $returns): array
    {
        $results = [];

        foreach ($returns as $returnData) {
            $results[] = $this->pushReturn($device, $returnData);
        }

        return [
            'api_version' => '1',
            'server_time' => now()->toIso8601String(),
            'results' => $results,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function pushReturn(PosDevice $device, array $data): array
    {
        $uuid = Str::lower(trim((string) ($data['uuid'] ?? '')));

        $existing = CreditNote::query()->where('uuid', $uuid)->first();

        if ($existing !== null) {
            return $this->result($uuid, 'duplicate', $existing);
        }

        $cashier = $this->cashierResolver->resolve((int) $device->tenant_id, $data['cashier_uuid'] ?? null);

        if ($cashier === null) {
            return $this->rejectedResult($uuid, ['El cajero no existe o no puede operar el POS en esta tienda.']);
        }

        $saleUuid = Str::lower(trim((string) ($data['sale_uuid'] ?? '')));
        $sale = $saleUuid !== ''
            ? Sale::query()->where('uuid', $saleUuid)->first()
            : null;

        if ($sale === null) {
            return $this->rejectedResult($uuid, ['La venta original no existe en esta tienda.']);
        }

        $cashSession = null;

        if (isset($data['cash_session_uuid']) && trim((string) $data['cash_session_uuid']) !== '') {
            $cashSessionUuid = Str::lower(trim((string) $data['cash_session_uuid']));

            $cashSession = CashSession::query()
                ->where('uuid', $cashSessionUuid)
                ->where('pos_device_id', $device->id)
                ->first();

            if ($cashSession === null || $cashSession->status !== CashSessionStatus::Open) {
                return $this->rejectedResult($uuid, ['La sesión de caja no existe, está cerrada o no pertenece a esta terminal.']);
            }
        }

        $itemsInput = is_array($data['items'] ?? null) ? $data['items'] : [];

        if ($itemsInput === []) {
            return $this->rejectedResult($uuid, ['La devolución debe incluir al menos una línea.']);
        }

        $sale->loadMissing('items');
        $itemsByProduct = $sale->items->groupBy(fn (SaleItem $item): string => Str::lower($item->product_uuid));
        $lines = [];
        $errors = [];

        foreach ($itemsInput as $lineData) {
            $productUuid = Str::lower(trim((string) ($lineData['product_uuid'] ?? '')));
            $quantity = round((float) ($lineData['quantity'] ?? 0), 3);

            if ($productUuid === '' || $quantity <= 0) {
                $errors[] = 'Una línea de devolución tiene producto o cantidad inválida.';

                continue;
            }

            $matches = $itemsByProduct->get($productUuid);

            if ($matches === null || $matches->isEmpty()) {
                $errors[] = "El producto {$productUuid} no pertenece a la venta original.";

                continue;
            }

            if ($matches->count() > 1) {
                $errors[] = "La venta tiene líneas duplicadas para el producto {$productUuid}; regístrala desde el backoffice.";

                continue;
            }

            /** @var SaleItem $saleItem */
            $saleItem = $matches->first();
            $lines[$saleItem->id] = round(($lines[$saleItem->id] ?? 0) + $quantity, 3);
        }

        if ($errors !== []) {
            return $this->rejectedResult($uuid, $errors);
        }

        try {
            $returnedAt = isset($data['returned_at']) && $data['returned_at'] !== null
                ? Carbon::parse((string) $data['returned_at'])->setTimezone((string) config('app.timezone', 'UTC'))
                : now();
        } catch (Throwable) {
            return $this->rejectedResult($uuid, ['La fecha de devolución no es válida.']);
        }

        $notes = isset($data['notes']) && trim((string) $data['notes']) !== ''
            ? mb_substr(trim((string) $data['notes']), 0, 1000)
            : null;
        $refundMethod = Str::lower(trim((string) ($data['refund_method'] ?? '')));
        $canOverride = in_array($cashier->roleEnum(), [MembershipRole::Owner, MembershipRole::Admin], true);

        try {
            $creditNote = $this->createReturn(
                sale: $sale,
                lines: $lines,
                refundMethod: $refundMethod,
                uuid: $uuid,
                returnedAt: $returnedAt,
                notes: $notes,
                source: 'pos',
                actor: $cashier->user,
                cashier: $cashier,
                cashSession: $cashSession,
                canOverride: $canOverride,
            );
        } catch (ValidationException $exception) {
            return $this->rejectedResult($uuid, collect($exception->errors())->flatten()->values()->all());
        } catch (Throwable $exception) {
            report($exception);

            return $this->rejectedResult($uuid, ['No se pudo registrar la devolución en el servidor.']);
        }

        return $this->result($uuid, 'accepted', $creditNote);
    }

    /**
     * @return array<int, float> sale_item_id => quantity
     */
    private function linesFromBackoffice(mixed $input): array
    {
        if (! is_array($input)) {
            throw ValidationException::withMessages([
                'items' => 'Indica al menos una cantidad a devolver.',
            ]);
        }

        $lines = [];

        foreach ($input as $line) {
            if (! is_array($line)) {
                continue;
            }

            $saleItemId = (int) ($line['sale_item_id'] ?? 0);
            $quantity = round((float) ($line['quantity'] ?? 0), 3);

            if ($saleItemId <= 0 || $quantity <= 0) {
                continue;
            }

            $lines[$saleItemId] = round(($lines[$saleItemId] ?? 0) + $quantity, 3);
        }

        if ($lines === []) {
            throw ValidationException::withMessages([
                'items' => 'Indica al menos una cantidad a devolver.',
            ]);
        }

        return $lines;
    }

    /**
     * @param  array<int, float>  $lines  sale_item_id => quantity
     */
    private function createReturn(
        Sale $sale,
        array $lines,
        string $refundMethod,
        string $uuid,
        Carbon $returnedAt,
        ?string $notes,
        string $source,
        User $actor,
        ?Membership $cashier,
        ?CashSession $cashSession,
        bool $canOverride,
    ): CreditNote {
        if (! in_array($refundMethod, ['cash', 'card', 'transfer'], true)) {
            throw ValidationException::withMessages([
                'refund_method' => 'El método de reembolso no es válido.',
            ]);
        }

        return DB::transaction(function () use (
            $sale,
            $lines,
            $refundMethod,
            $uuid,
            $returnedAt,
            $notes,
            $source,
            $actor,
            $cashier,
            $cashSession,
            $canOverride,
        ): CreditNote {
            /** @var Sale $lockedSale */
            $lockedSale = Sale::query()
                ->whereKey($sale->id)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedSale->load(['items', 'payments']);

            $saleItems = $lockedSale->items->keyBy('id');
            $returnedByItem = CreditNoteItem::query()
                ->where('tenant_id', $lockedSale->tenant_id)
                ->whereIn('sale_item_id', array_keys($lines))
                ->selectRaw('sale_item_id, SUM(quantity) as returned_quantity')
                ->groupBy('sale_item_id')
                ->pluck('returned_quantity', 'sale_item_id');

            $itemsData = [];
            $subtotalTotal = 0.0;
            $taxTotal = 0.0;
            $total = 0.0;

            foreach ($lines as $saleItemId => $quantity) {
                /** @var SaleItem|null $saleItem */
                $saleItem = $saleItems->get($saleItemId);

                if ($saleItem === null) {
                    throw ValidationException::withMessages([
                        'items' => 'Una de las líneas no pertenece a la venta original.',
                    ]);
                }

                $quantity = round((float) $quantity, 3);

                if ($quantity <= 0) {
                    continue;
                }

                $alreadyReturned = round((float) ($returnedByItem[$saleItemId] ?? 0), 3);
                $returnable = round((float) $saleItem->quantity - $alreadyReturned, 3);

                if ($quantity > $returnable + 0.0005) {
                    throw ValidationException::withMessages([
                        'items' => "La cantidad a devolver de {$saleItem->product_name} supera lo disponible ({$returnable}).",
                    ]);
                }

                $unitPrice = (float) $saleItem->unit_price;
                $taxRate = (float) $saleItem->tax_rate;
                $taxIncluded = (bool) $saleItem->tax_included;
                $grossBase = round($quantity * $unitPrice, 2);
                $saleItemQuantity = (float) $saleItem->quantity;
                $saleItemDiscount = (float) $saleItem->discount_amount;
                $discountAmount = 0.0;

                if ($saleItemDiscount > 0 && $saleItemQuantity > 0) {
                    $discountAmount = abs($quantity - $saleItemQuantity) < 0.0005
                        ? round($saleItemDiscount, 2)
                        : round($saleItemDiscount * ($quantity / $saleItemQuantity), 2);
                    $discountAmount = min($discountAmount, $grossBase);
                }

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

                $subtotalTotal += $lineSubtotal;
                $taxTotal += $lineTax;
                $total += $lineTotal;

                $itemsData[] = [
                    'tenant_id' => $lockedSale->tenant_id,
                    'sale_item_id' => $saleItem->id,
                    'product_id' => $saleItem->product_id,
                    'product_uuid' => $saleItem->product_uuid,
                    'product_name' => $saleItem->product_name,
                    'sku' => $saleItem->sku,
                    'quantity' => number_format($quantity, 3, '.', ''),
                    'unit_price' => number_format($unitPrice, 2, '.', ''),
                    'discount_amount' => number_format($discountAmount, 2, '.', ''),
                    'tax_rate' => number_format($taxRate, 2, '.', ''),
                    'tax_included' => $taxIncluded,
                    'line_subtotal' => number_format($lineSubtotal, 2, '.', ''),
                    'line_tax' => number_format($lineTax, 2, '.', ''),
                    'line_total' => number_format($lineTotal, 2, '.', ''),
                ];
            }

            if ($itemsData === []) {
                throw ValidationException::withMessages([
                    'items' => 'Indica al menos una cantidad a devolver.',
                ]);
            }

            $originalMethods = $lockedSale->payments
                ->pluck('method')
                ->map(fn (mixed $method): string => Str::lower(trim((string) $method)))
                ->unique()
                ->values()
                ->all();

            if (! $canOverride && ! in_array($refundMethod, $originalMethods, true)) {
                throw ValidationException::withMessages([
                    'refund_method' => 'Solo un dueño o administrador puede reembolsar con un método distinto al original.',
                ]);
            }

            $subtotalTotal = round($subtotalTotal, 2);
            $taxTotal = round($taxTotal, 2);
            $total = round($total, 2);
            $saleAdjustment = round((float) $lockedSale->adjustment_amount, 2);
            $saleBaseTotal = round((float) $lockedSale->items->sum('line_total'), 2);
            $previousAdjustment = round(
                (float) CreditNote::query()
                    ->where('tenant_id', $lockedSale->tenant_id)
                    ->where('sale_id', $lockedSale->id)
                    ->sum('adjustment_amount'),
                2,
            );
            $previousReturnedBase = round(
                (float) DB::table('credit_note_items')
                    ->join('credit_notes', 'credit_notes.id', '=', 'credit_note_items.credit_note_id')
                    ->where('credit_notes.tenant_id', $lockedSale->tenant_id)
                    ->where('credit_notes.sale_id', $lockedSale->id)
                    ->where('credit_note_items.tenant_id', $lockedSale->tenant_id)
                    ->sum('credit_note_items.line_total'),
                2,
            );
            $cumulativeReturnedBase = round($previousReturnedBase + $total, 2);
            $adjustmentShare = 0.0;

            if (abs($saleAdjustment) > 0.0001 && $saleBaseTotal > 0) {
                $ratio = max(0.0, min(1.0, $cumulativeReturnedBase / $saleBaseTotal));
                $targetCumulative = abs($cumulativeReturnedBase - $saleBaseTotal) < 0.005
                    ? $saleAdjustment
                    : round($saleAdjustment * $ratio, 2);
                $adjustmentShare = round($targetCumulative - $previousAdjustment, 2);
            }

            $refundTotal = round($total + $adjustmentShare, 2);

            if ($refundTotal < 0) {
                $refundTotal = 0.0;
                $adjustmentShare = round(-$total, 2);
            }

            $series = Str::upper(trim((string) config('pos.return_series', 'NC'))) ?: 'NC';

            if (preg_match('/^[A-Z0-9-]{1,10}$/', $series) !== 1) {
                $series = 'NC';
            }

            $number = $this->nextNumber((int) $lockedSale->tenant_id, $series);
            $trimmedNotes = $notes !== null && trim($notes) !== '' ? mb_substr(trim($notes), 0, 1000) : null;

            $creditNote = CreditNote::query()->create([
                'tenant_id' => $lockedSale->tenant_id,
                'uuid' => $uuid,
                'series' => $series,
                'number' => $number,
                'sale_id' => $lockedSale->id,
                'branch_id' => $lockedSale->branch_id,
                'warehouse_id' => $lockedSale->warehouse_id,
                'cash_session_id' => $cashSession?->id,
                'cashier_membership_id' => $cashier?->id,
                'cashier_uuid' => $cashier?->uuid,
                'cashier_name' => $cashier?->user?->name,
                'created_by' => $actor->id,
                'created_by_name' => $actor->name,
                'source' => $source,
                'refund_method' => $refundMethod,
                'subtotal' => number_format($subtotalTotal, 2, '.', ''),
                'tax_total' => number_format($taxTotal, 2, '.', ''),
                'total' => number_format($refundTotal, 2, '.', ''),
                'refund_amount' => number_format($refundTotal, 2, '.', ''),
                'adjustment_amount' => number_format($adjustmentShare, 2, '.', ''),
                'notes' => $trimmedNotes,
                'returned_at' => $returnedAt,
            ]);

            foreach ($itemsData as $itemData) {
                $creditNote->items()->create($itemData);
            }

            $creditNote->load('items.product');
            $this->stockManager->recordReturn($creditNote, $actor);

            return $creditNote->fresh(['items', 'sale']);
        });
    }

    private function nextNumber(int $tenantId, string $series): int
    {
        $sequence = PosNumberSequence::query()->firstOrCreate(
            ['tenant_id' => $tenantId, 'series' => $series],
            ['last_number' => 0],
        );

        $locked = PosNumberSequence::query()
            ->whereKey($sequence->id)
            ->lockForUpdate()
            ->firstOrFail();

        $number = (int) $locked->last_number + 1;
        $locked->update(['last_number' => $number]);

        return $number;
    }

    /**
     * @return array<string, mixed>
     */
    private function result(string $uuid, string $status, CreditNote $creditNote): array
    {
        return [
            'uuid' => $uuid,
            'status' => $status,
            'credit_note' => $this->creditNotePayload($creditNote),
            'errors' => [],
        ];
    }

    /**
     * @param  array<int, string>  $errors
     * @return array<string, mixed>
     */
    private function rejectedResult(string $uuid, array $errors): array
    {
        return [
            'uuid' => $uuid,
            'status' => 'rejected',
            'credit_note' => null,
            'errors' => $errors,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function creditNotePayload(CreditNote $creditNote): array
    {
        $creditNote->loadMissing(['items']);

        return [
            'uuid' => $creditNote->uuid,
            'series' => $creditNote->series,
            'number' => (int) $creditNote->number,
            'folio' => $creditNote->folio(),
            'source' => $creditNote->source,
            'refund_method' => $creditNote->refund_method,
            'refund_amount' => (string) $creditNote->refund_amount,
            'subtotal' => (string) $creditNote->subtotal,
            'tax_total' => (string) $creditNote->tax_total,
            'total' => (string) $creditNote->total,
            'adjustment_amount' => (string) $creditNote->adjustment_amount,
            'returned_at' => $creditNote->returned_at?->toIso8601String(),
            'notes' => $creditNote->notes,
            'cashier_uuid' => $creditNote->cashier_uuid,
            'cashier_name' => $creditNote->cashier_name,
            'items' => $creditNote->items
                ->map(fn (CreditNoteItem $item): array => [
                    'product_uuid' => $item->product_uuid,
                    'product_name' => $item->product_name,
                    'sku' => $item->sku,
                    'quantity' => (string) $item->quantity,
                    'unit_price' => (string) $item->unit_price,
                    'discount_amount' => (string) $item->discount_amount,
                    'tax_rate' => (string) $item->tax_rate,
                    'tax_included' => (bool) $item->tax_included,
                    'line_subtotal' => (string) $item->line_subtotal,
                    'line_tax' => (string) $item->line_tax,
                    'line_total' => (string) $item->line_total,
                ])
                ->values()
                ->all(),
        ];
    }
}
