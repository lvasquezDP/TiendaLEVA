import { PosApiError, claimNumberRange, pushSales } from './api';
import type { PosOutboxEntry } from './db';
import { db, getMeta, setMeta } from './db';
import { round3 } from './pricing';
import type {
    NumberingState,
    PosDeviceInfo,
    PosNumberingInfo,
    PosReceipt,
    PosReceiptItem,
    PosReceiptPayment,
    PosReviewReason,
    PosSalePayload,
    PosSaleTotals,
} from './types';

const PUSH_BATCH_SIZE = 200;

export interface FlushOutcome {
    synced: PosReceipt[];
    rejected: Array<{ uuid: string; errors: string[]; receipt: PosReceipt }>;
}

export async function countQueuedSales(): Promise<number> {
    return db.outbox.count();
}

/**
 * Reserva el siguiente folio local. Si no hay rango vigente (o se agotó) pide
 * uno nuevo al servidor; el número se avanza antes del push para que nunca se
 * reutilice un folio tras un fallo de red.
 */
export async function reserveNextFolio(token: string): Promise<{ series: string; number: number }> {
    const numbering = await getMeta<PosNumberingInfo>('numbering');
    const series = (numbering?.default_series ?? 'POS').toUpperCase();
    let state = await getMeta<NumberingState>('numbering_state');

    if (!state || state.series !== series || state.nextNumber > state.rangeEnd) {
        const range = await claimNumberRange(token, series);
        state = { series: range.series, nextNumber: range.start, rangeEnd: range.end };
    }

    const number = state.nextNumber;

    await setMeta('numbering_state', { ...state, nextNumber: number + 1 } satisfies NumberingState);

    return { series: state.series, number };
}

export function buildReceipt(params: {
    uuid: string;
    series: string;
    number: number;
    soldAt: string;
    items: PosReceiptItem[];
    payments: PosReceiptPayment[];
    totals: PosSaleTotals;
    cashReceived: string | null;
    change: string | null;
    device: PosDeviceInfo;
    tenantName: string;
    receiptFooter: string;
}): PosReceipt {
    return {
        uuid: params.uuid,
        folio: `${params.series}-${params.number}`,
        series: params.series,
        number: params.number,
        sold_at: params.soldAt,
        status: 'queued',
        subtotal: params.totals.subtotal,
        tax_total: params.totals.tax_total,
        total: params.totals.total,
        items: params.items,
        payments: params.payments,
        review_reasons: [],
        cash_received: params.cashReceived,
        change: params.change,
        warehouse_uuid: params.device.warehouse.uuid,
        tenant_name: params.tenantName,
        device_name: params.device.name,
        branch_name: params.device.branch.name,
        warehouse_name: params.device.warehouse.name,
        receipt_footer: params.receiptFooter !== '' ? params.receiptFooter : null,
    };
}

export async function queueSale(payload: PosSalePayload, receipt: PosReceipt): Promise<PosOutboxEntry> {
    const entry: PosOutboxEntry = {
        uuid: payload.uuid,
        created_at: payload.sold_at,
        payload,
        receipt,
    };

    await db.outbox.put(entry);

    return entry;
}

async function applyLocalStock(entry: PosOutboxEntry): Promise<void> {
    const warehouseUuid = entry.receipt.warehouse_uuid;

    if (!warehouseUuid) {
        return;
    }

    const stocks = await db.stocks.where('warehouse_uuid').equals(warehouseUuid).toArray();

    for (const item of entry.payload.items) {
        const product = await db.products.get(item.product_uuid);

        if (!product?.track_stock) {
            continue;
        }

        const stock = stocks.find((row) => row.product_uuid === item.product_uuid);

        if (!stock) {
            continue;
        }

        const nextQuantity = round3(Number(stock.quantity) - Number(item.quantity));

        await db.stocks.put({
            ...stock,
            quantity: nextQuantity.toFixed(3),
            updated_at: new Date().toISOString(),
        });
    }
}

/**
 * Envía las ventas pendientes del outbox. Las aceptadas/duplicadas/needs_review
 * se guardan como recibos locales y descuentan stock local; las rechazadas se
 * eliminan del outbox y se devuelven con sus errores. Si la red falla, el
 * outbox queda intacto para reintentar (idempotencia por uuid en el servidor).
 */
export async function flushOutbox(token: string): Promise<FlushOutcome> {
    const entries = await db.outbox.orderBy('created_at').toArray();
    const synced: PosReceipt[] = [];
    const rejected: FlushOutcome['rejected'] = [];

    for (let offset = 0; offset < entries.length; offset += PUSH_BATCH_SIZE) {
        const batch = entries.slice(offset, offset + PUSH_BATCH_SIZE);
        const response = await pushSales(
            token,
            batch.map((entry) => entry.payload),
        );
        const byUuid = new Map(batch.map((entry) => [entry.uuid.toLowerCase(), entry]));

        for (const result of response.results) {
            const uuid = result.uuid.toLowerCase();
            const entry = byUuid.get(uuid) ?? batch.find((candidate) => candidate.uuid === result.uuid);

            if (!entry) {
                continue;
            }

            if (result.status === 'rejected') {
                await db.outbox.delete(entry.uuid);
                rejected.push({ uuid: entry.uuid, errors: result.errors, receipt: entry.receipt });
                continue;
            }

            const receipt: PosReceipt = {
                ...entry.receipt,
                status: result.sale_status === 'needs_review' ? 'needs_review' : 'accepted',
                subtotal: result.totals?.subtotal ?? entry.receipt.subtotal,
                tax_total: result.totals?.tax_total ?? entry.receipt.tax_total,
                total: result.totals?.total ?? entry.receipt.total,
                review_reasons: (result.review_reasons ?? []) as PosReviewReason[],
            };

            await db.receipts.put(receipt);
            await db.outbox.delete(entry.uuid);
            await applyLocalStock(entry);
            synced.push(receipt);
        }
    }

    return { synced, rejected };
}

export function isUnauthorized(error: unknown): boolean {
    return error instanceof PosApiError && error.status === 401;
}

export function isNetworkError(error: unknown): boolean {
    return error instanceof PosApiError && error.status === 0;
}
