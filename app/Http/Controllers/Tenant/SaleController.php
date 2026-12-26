<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\SaleStatus;
use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Tenancy\TenantAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends TenantController
{
    public function index(Request $request): Response
    {
        $tenant = $this->tenant();
        $status = (string) $request->query('status', '');
        $deviceId = $request->integer('device_id');
        $from = $this->parseDate($request->query('from'));
        $to = $this->parseDate($request->query('to'));

        if (! array_key_exists($status, SaleStatus::options())) {
            $status = '';
        }

        $sales = Sale::query()
            ->with(['posDevice:id,name', 'branch:id,name', 'warehouse:id,name'])
            ->withCount(['items', 'creditNotes'])
            ->when($status !== '', fn (Builder $query): Builder => $query->where('status', $status))
            ->when($deviceId > 0, fn (Builder $query): Builder => $query->where('pos_device_id', $deviceId))
            ->when($from !== null, fn (Builder $query): Builder => $query->whereDate('sold_at', '>=', $from))
            ->when($to !== null, fn (Builder $query): Builder => $query->whereDate('sold_at', '<=', $to))
            ->orderByDesc('sold_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Sale $sale): array => [
                'id' => $sale->id,
                'folio' => $sale->folio(),
                'series' => $sale->series,
                'number' => $sale->number,
                'sold_at' => $sale->sold_at?->toIso8601String(),
                'status' => $sale->status->value,
                'status_label' => $sale->status->label(),
                'review_reasons' => $sale->review_reasons ?? [],
                'items_count' => $sale->items_count,
                'subtotal' => $sale->subtotal,
                'tax_total' => $sale->tax_total,
                'total' => $sale->total,
                'adjustment_amount' => $sale->adjustment_amount,
                'device' => $sale->posDevice?->name,
                'branch' => $sale->branch?->name,
                'warehouse' => $sale->warehouse?->name,
                'cashier' => $sale->cashier_name,
                'credit_notes_count' => $sale->credit_notes_count,
            ]);

        return Inertia::render('tenant/sales/index', [
            'sales' => $sales,
            'devices' => $tenant->posDevices()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($device): array => [
                    'id' => $device->id,
                    'name' => $device->name,
                ]),
            'statuses' => SaleStatus::options(),
            'reviewCount' => Sale::query()->where('status', SaleStatus::NeedsReview->value)->count(),
            'filters' => [
                'status' => $status !== '' ? $status : null,
                'device_id' => $deviceId > 0 ? $deviceId : null,
                'from' => $from?->toDateString(),
                'to' => $to?->toDateString(),
            ],
        ]);
    }

    public function show(Request $request, Sale $sale, TenantAccess $access): Response
    {
        $sale->load([
            'items',
            'payments',
            'posDevice:id,name',
            'branch:id,name',
            'warehouse:id,name',
            'reviewer:id,name',
            'creditNotes' => fn ($query) => $query->withCount('items')->orderByDesc('id'),
        ]);

        $returnedByItem = CreditNoteItem::query()
            ->where('tenant_id', $sale->tenant_id)
            ->whereIn('sale_item_id', $sale->items->pluck('id')->all())
            ->selectRaw('sale_item_id, SUM(quantity) as returned_quantity')
            ->groupBy('sale_item_id')
            ->pluck('returned_quantity', 'sale_item_id');

        return Inertia::render('tenant/sales/show', [
            'sale' => [
                'id' => $sale->id,
                'uuid' => $sale->uuid,
                'folio' => $sale->folio(),
                'series' => $sale->series,
                'number' => $sale->number,
                'status' => $sale->status->value,
                'status_label' => $sale->status->label(),
                'review_reasons' => $sale->review_reasons ?? [],
                'subtotal' => $sale->subtotal,
                'discount_total' => $sale->discount_total,
                'tax_total' => $sale->tax_total,
                'total' => $sale->total,
                'tip_amount' => $sale->tip_amount,
                'adjustment_amount' => $sale->adjustment_amount,
                'adjustment_reason' => $sale->adjustment_reason,
                'sold_at' => $sale->sold_at?->toIso8601String(),
                'synced_at' => $sale->synced_at?->toIso8601String(),
                'reviewed_at' => $sale->reviewed_at?->toIso8601String(),
                'notes' => $sale->notes,
                'device' => $sale->posDevice?->only(['id', 'name']),
                'branch' => $sale->branch?->only(['id', 'name']),
                'warehouse' => $sale->warehouse?->only(['id', 'name']),
                'cashier' => $sale->cashier_name,
                'cashier_uuid' => $sale->cashier_uuid,
                'reviewer' => $sale->reviewer?->only(['id', 'name']),
                'items' => $sale->items->map(function (SaleItem $item) use ($returnedByItem): array {
                    $returned = round((float) ($returnedByItem[$item->id] ?? 0), 3);

                    return [
                        'id' => $item->id,
                        'product_name' => $item->product_name,
                        'sku' => $item->sku,
                        'quantity' => (float) $item->quantity,
                        'returned_quantity' => $returned,
                        'returnable_quantity' => max(0, round((float) $item->quantity - $returned, 3)),
                        'unit_price' => $item->unit_price,
                        'discount_type' => $item->discount_type,
                        'discount_value' => $item->discount_value,
                        'discount_amount' => $item->discount_amount,
                        'discount_reason' => $item->discount_reason,
                        'tax_rate' => $item->tax_rate,
                        'tax_included' => $item->tax_included,
                        'line_subtotal' => $item->line_subtotal,
                        'line_tax' => $item->line_tax,
                        'line_total' => $item->line_total,
                    ];
                }),
                'payments' => $sale->payments->map(fn (SalePayment $payment): array => [
                    'id' => $payment->id,
                    'method' => $payment->method,
                    'amount' => $payment->amount,
                    'reference' => $payment->reference,
                ]),
                'credit_notes' => $sale->creditNotes->map(fn (CreditNote $note): array => [
                    'id' => $note->id,
                    'folio' => $note->folio(),
                    'returned_at' => $note->returned_at?->toIso8601String(),
                    'refund_method' => $note->refund_method,
                    'refund_amount' => $note->refund_amount,
                    'total' => $note->total,
                    'source' => $note->source,
                    'cashier' => $note->cashier_name,
                    'items_count' => $note->items_count,
                ])->values(),
            ],
            'canOverrideRefund' => $request->user() !== null
                && $access->can($request->user(), $this->tenant(), 'returns.refund_override'),
        ]);
    }

    public function review(Request $request, Sale $sale): RedirectResponse
    {
        if ($sale->status !== SaleStatus::NeedsReview) {
            return back()->with('error', 'La venta no requiere revisión.');
        }

        $sale->update([
            'status' => SaleStatus::Accepted,
            'reviewed_at' => now(),
            'reviewed_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Venta marcada como revisada.');
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! Carbon::hasFormat($value, 'Y-m-d')) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
    }
}
