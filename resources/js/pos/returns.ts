import { db, nextQueueSeq } from './db';
import { calculateLine, round2, round3 } from './pricing';
import type { PosCashier, PosCreditNoteLocal, PosCreditNoteResult, PosReceipt, PosReturnPayload } from './types';

export interface SelectedReturnLine {
    product_uuid: string;
    product_name: string;
    sku: string | null;
    quantity: number;
    unit_price: string;
    discount_amount?: number;
    tax_rate: string;
    tax_included: boolean;
}

export function getReceiptBaseTotal(receipt: PosReceipt): number {
    return round2(receipt.items.reduce((sum, item) => sum + Number(item.line_total), 0));
}

export async function getSaleReturnContext(saleUuid: string): Promise<{ returnedBase: number; adjustmentRefunded: number }> {
    const notes = await db.credit_notes.filter((note) => note.sale_uuid === saleUuid && note.status !== 'rejected').toArray();
    let returnedBase = 0;
    let adjustmentRefunded = 0;

    for (const note of notes) {
        adjustmentRefunded = round2(adjustmentRefunded + Number(note.adjustment_amount ?? 0));

        for (const item of note.items) {
            returnedBase = round2(returnedBase + Number(item.line_total));
        }
    }

    return { returnedBase, adjustmentRefunded };
}

/**
 * Porción del ajuste de la venta que corresponde a una devolución. El ajuste
 * (positivo o negativo) se reparte de forma proporcional al total de líneas
 * devueltas sobre el total de líneas de la venta; la última devolución que
 * completa la venta recibe el remanente para que el reembolso total cuadre
 * exactamente con `sale.total`. Debe coincidir con CreditNoteManager en PHP.
 */
export function calculateReturnAdjustmentShare(params: {
    saleAdjustment: number;
    saleBaseTotal: number;
    previousReturnedBase: number;
    previousAdjustmentRefunded: number;
    currentReturnedBase: number;
}): number {
    const adjustment = round2(params.saleAdjustment);
    const saleBase = round2(params.saleBaseTotal);

    if (Math.abs(adjustment) < 0.0001 || saleBase <= 0) {
        return 0;
    }

    const cumulativeBase = round2(params.previousReturnedBase + params.currentReturnedBase);
    const ratio = Math.max(0, Math.min(1, cumulativeBase / saleBase));
    const targetCumulative = Math.abs(cumulativeBase - saleBase) < 0.005 ? adjustment : round2(adjustment * ratio);
    const share = round2(targetCumulative - round2(params.previousAdjustmentRefunded));

    return Object.is(share, -0) ? 0 : share;
}

export function refundTotalWithAdjustment(baseTotal: number, adjustmentShare: number): number {
    return Math.max(0, round2(baseTotal + adjustmentShare));
}

export async function getReturnedQuantities(saleUuid: string): Promise<Record<string, number>> {
    const notes = await db.credit_notes.filter((note) => note.sale_uuid === saleUuid && note.status !== 'rejected').toArray();
    const quantities: Record<string, number> = {};

    for (const note of notes) {
        for (const item of note.items) {
            quantities[item.product_uuid] = round3((quantities[item.product_uuid] ?? 0) + Number(item.quantity));
        }
    }

    return quantities;
}

export async function createLocalReturn(params: {
    receipt: PosReceipt;
    lines: SelectedReturnLine[];
    refundMethod: string;
    notes: string;
    cashSessionUuid: string | null;
    cashier: PosCashier;
}): Promise<PosCreditNoteLocal> {
    if (params.lines.length === 0) {
        throw new Error('No hay artículos seleccionados para devolver.');
    }

    let subtotal = 0;
    let taxTotal = 0;
    let total = 0;

    const items = params.lines.map((line) => {
        const calculated = calculateLine(
            line.quantity,
            Number(line.unit_price),
            Number(line.tax_rate),
            line.tax_included,
            'amount',
            line.discount_amount ?? 0,
        );
        subtotal = round2(subtotal + calculated.subtotal);
        taxTotal = round2(taxTotal + calculated.tax);
        total = round2(total + calculated.total);

        return {
            product_uuid: line.product_uuid,
            product_name: line.product_name,
            sku: line.sku,
            quantity: round3(line.quantity).toFixed(3),
            unit_price: Number(line.unit_price).toFixed(2),
            discount_amount: calculated.discount.toFixed(2),
            tax_rate: Number(line.tax_rate).toFixed(2),
            tax_included: line.tax_included,
            line_subtotal: calculated.subtotal.toFixed(2),
            line_tax: calculated.tax.toFixed(2),
            line_total: calculated.total.toFixed(2),
        };
    });

    const uuid = crypto.randomUUID();
    const returnedAt = new Date().toISOString();
    const notes = params.notes.trim() !== '' ? params.notes.trim() : null;
    const previous = await getSaleReturnContext(params.receipt.uuid);
    const adjustmentShare = calculateReturnAdjustmentShare({
        saleAdjustment: Number(params.receipt.adjustment_amount ?? 0),
        saleBaseTotal: getReceiptBaseTotal(params.receipt),
        previousReturnedBase: previous.returnedBase,
        previousAdjustmentRefunded: previous.adjustmentRefunded,
        currentReturnedBase: total,
    });
    const refundTotal = refundTotalWithAdjustment(total, adjustmentShare);
    const appliedAdjustmentShare = round2(refundTotal - total);
    const payload: PosReturnPayload = {
        uuid,
        sale_uuid: params.receipt.uuid,
        cash_session_uuid: params.cashSessionUuid,
        cashier_uuid: params.cashier.uuid,
        refund_method: params.refundMethod,
        returned_at: returnedAt,
        notes,
        items: items.map((item) => ({
            product_uuid: item.product_uuid,
            quantity: item.quantity,
        })),
    };

    const local: PosCreditNoteLocal = {
        uuid,
        sale_uuid: params.receipt.uuid,
        sale_folio: params.receipt.folio,
        warehouse_uuid: params.receipt.warehouse_uuid,
        cash_session_uuid: params.cashSessionUuid,
        cashier_uuid: params.cashier.uuid,
        cashier_name: params.cashier.name,
        refund_method: params.refundMethod,
        returned_at: returnedAt,
        notes,
        status: 'pending',
        series: null,
        number: null,
        folio: null,
        subtotal: subtotal.toFixed(2),
        tax_total: taxTotal.toFixed(2),
        total: refundTotal.toFixed(2),
        refund_amount: refundTotal.toFixed(2),
        adjustment_amount: appliedAdjustmentShare.toFixed(2),
        items,
        error: null,
    };

    const seq = await nextQueueSeq();

    await db.transaction('rw', [db.credit_notes, db.return_outbox], async () => {
        await db.credit_notes.put(local);
        await db.return_outbox.put({
            uuid,
            created_at: returnedAt,
            seq,
            payload,
        });
    });

    return local;
}

export async function applyLocalStockForReturn(note: PosCreditNoteLocal): Promise<void> {
    const warehouseUuid = note.warehouse_uuid;

    if (!warehouseUuid) {
        return;
    }

    for (const item of note.items) {
        const product = await db.products.get(item.product_uuid);

        if (!product?.track_stock) {
            continue;
        }

        const stock = await db.stocks
            .where('warehouse_uuid')
            .equals(warehouseUuid)
            .and((row) => row.product_uuid === item.product_uuid)
            .first();

        if (!stock) {
            continue;
        }

        const nextQuantity = round3(Number(stock.quantity) + Number(item.quantity));

        await db.stocks.put({
            ...stock,
            quantity: nextQuantity.toFixed(3),
            updated_at: new Date().toISOString(),
        });
    }
}

export async function markReturnSynced(uuid: string, creditNote: PosCreditNoteResult): Promise<PosCreditNoteLocal | null> {
    const local = await db.credit_notes.get(uuid);

    if (!local) {
        return null;
    }

    const updated: PosCreditNoteLocal = {
        ...local,
        status: 'accepted',
        series: creditNote.series,
        number: creditNote.number,
        folio: creditNote.folio,
        subtotal: creditNote.subtotal,
        tax_total: creditNote.tax_total,
        total: creditNote.total,
        refund_amount: creditNote.refund_amount,
        adjustment_amount: creditNote.adjustment_amount ?? local.adjustment_amount ?? '0.00',
        returned_at: creditNote.returned_at ?? local.returned_at,
        notes: creditNote.notes,
        cashier_name: creditNote.cashier_name ?? local.cashier_name,
        items: creditNote.items.map((item) => ({
            product_uuid: item.product_uuid,
            product_name: item.product_name,
            sku: item.sku,
            quantity: item.quantity,
            unit_price: item.unit_price,
            discount_amount: item.discount_amount ?? '0.00',
            tax_rate: item.tax_rate,
            tax_included: item.tax_included,
            line_subtotal: item.line_subtotal,
            line_tax: item.line_tax,
            line_total: item.line_total,
        })),
        error: null,
    };

    await db.credit_notes.put(updated);
    await applyLocalStockForReturn(updated);

    return updated;
}

export async function markReturnRejected(uuid: string, errors: string[]): Promise<void> {
    const local = await db.credit_notes.get(uuid);

    if (!local) {
        return;
    }

    await db.credit_notes.put({
        ...local,
        status: 'rejected',
        error: errors.join(' ') || 'La devolución fue rechazada por el servidor.',
    });
}
