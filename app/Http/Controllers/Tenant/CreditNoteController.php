<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Requests\Tenant\StoreCreditNoteRequest;
use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\Sale;
use App\Services\Sales\CreditNoteManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CreditNoteController extends TenantController
{
    public function index(Request $request): Response
    {
        $creditNotes = CreditNote::query()
            ->with(['sale:id,series,number'])
            ->withCount('items')
            ->orderByDesc('returned_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (CreditNote $note): array => [
                'id' => $note->id,
                'uuid' => $note->uuid,
                'folio' => $note->folio(),
                'returned_at' => $note->returned_at?->toIso8601String(),
                'sale_id' => $note->sale_id,
                'sale_folio' => $note->sale?->folio(),
                'refund_method' => $note->refund_method,
                'refund_amount' => $note->refund_amount,
                'adjustment_amount' => $note->adjustment_amount,
                'total' => $note->total,
                'source' => $note->source,
                'cashier' => $note->cashier_name,
                'created_by' => $note->created_by_name,
                'items_count' => $note->items_count,
            ]);

        return Inertia::render('tenant/credit-notes/index', [
            'creditNotes' => $creditNotes,
        ]);
    }

    public function show(CreditNote $creditNote): Response
    {
        $creditNote->load([
            'items',
            'sale:id,series,number,uuid,total',
            'branch:id,name',
            'warehouse:id,name',
            'creator:id,name',
        ]);

        return Inertia::render('tenant/credit-notes/show', [
            'creditNote' => [
                'id' => $creditNote->id,
                'uuid' => $creditNote->uuid,
                'folio' => $creditNote->folio(),
                'series' => $creditNote->series,
                'number' => (int) $creditNote->number,
                'source' => $creditNote->source,
                'refund_method' => $creditNote->refund_method,
                'subtotal' => $creditNote->subtotal,
                'tax_total' => $creditNote->tax_total,
                'total' => $creditNote->total,
                'refund_amount' => $creditNote->refund_amount,
                'adjustment_amount' => $creditNote->adjustment_amount,
                'returned_at' => $creditNote->returned_at?->toIso8601String(),
                'notes' => $creditNote->notes,
                'sale' => $creditNote->sale === null ? null : [
                    'id' => $creditNote->sale->id,
                    'folio' => $creditNote->sale->folio(),
                    'uuid' => $creditNote->sale->uuid,
                ],
                'branch' => $creditNote->branch?->only(['id', 'name']),
                'warehouse' => $creditNote->warehouse?->only(['id', 'name']),
                'cashier' => $creditNote->cashier_name,
                'created_by' => $creditNote->created_by_name,
                'items' => $creditNote->items->map(fn (CreditNoteItem $item): array => [
                    'id' => $item->id,
                    'product_uuid' => $item->product_uuid,
                    'product_name' => $item->product_name,
                    'sku' => $item->sku,
                    'quantity' => (float) $item->quantity,
                    'unit_price' => $item->unit_price,
                    'discount_amount' => $item->discount_amount,
                    'tax_rate' => $item->tax_rate,
                    'tax_included' => $item->tax_included,
                    'line_subtotal' => $item->line_subtotal,
                    'line_tax' => $item->line_tax,
                    'line_total' => $item->line_total,
                ])->values(),
            ],
        ]);
    }

    public function store(StoreCreditNoteRequest $request, Sale $sale, CreditNoteManager $manager): RedirectResponse
    {
        $creditNote = $manager->createFromBackoffice($sale, $request->user(), $request->validated());

        return to_route('tenant.credit-notes.show', $creditNote)
            ->with('success', 'Nota de crédito '.$creditNote->folio().' registrada.');
    }
}
