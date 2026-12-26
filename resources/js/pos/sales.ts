import { PosApiError, claimNumberRange, pushCashMovements, pushCashSessions, pushReturns, pushSales } from './api';
import { markCashMovementAccepted, markCashMovementRejected, markCashSessionRejected, syncLocalCashSessionFromServer } from './cash';
import type { PosCashEvent, PosCashMovementLocal, PosOutboxEntry, PosReturnOutboxEntry } from './db';
import { db, getMeta, nextQueueSeq, setMeta } from './db';
import { round3 } from './pricing';
import { markReturnRejected, markReturnSynced } from './returns';
import type {
    NumberingState,
    PosCreditNoteLocal,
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

export interface CashRejectedEvent {
    uuid: string;
    type: string;
    errors: string[];
}

export interface ReturnRejectedEvent {
    uuid: string;
    errors: string[];
}

export interface CashMovementRejectedEvent {
    uuid: string;
    errors: string[];
}

export interface FlushOutcome {
    synced: PosReceipt[];
    rejected: Array<{ uuid: string; errors: string[]; receipt: PosReceipt }>;
    cashProcessed: number;
    cashRejected: CashRejectedEvent[];
    cashMovementsProcessed: number;
    cashMovementsRejected: CashMovementRejectedEvent[];
    returnsSynced: PosCreditNoteLocal[];
    returnsRejected: ReturnRejectedEvent[];
}

export interface PendingQueueSummary {
    sales: number;
    cashEvents: number;
    cashMovements: number;
    returns: number;
    total: number;
}

export async function countQueuedSales(): Promise<number> {
    return db.outbox.count();
}

export async function getPendingQueueSummary(): Promise<PendingQueueSummary> {
    const [sales, cashEvents, cashMovements, returns] = await Promise.all([
        db.outbox.count(),
        db.cash_events.count(),
        db.cash_movements.where('status').equals('pending').count(),
        db.return_outbox.count(),
    ]);

    return {
        sales,
        cashEvents,
        cashMovements,
        returns,
        total: sales + cashEvents + cashMovements + returns,
    };
}

let activeRangeClaim: Promise<void> | null = null;

async function claimRangeForSeries(token: string, series: string): Promise<void> {
    try {
        const range = await claimNumberRange(token, series);

        await setMeta('numbering_state', {
            series: range.series,
            nextNumber: range.start,
            rangeEnd: range.end,
        } satisfies NumberingState);
    } catch (error) {
        if (error instanceof PosApiError && error.status === 0) {
            throw new Error('No hay folios disponibles sin conexión. Conéctate y sincroniza para reclamar un rango.');
        }

        throw error;
    }
}

/**
 * Deja un rango de folios listo para vender sin red. Se llama al sincronizar
 * (y tras emparejar) para que la primera venta offline no dependa del servidor.
 */
export async function ensureNumberingRange(token: string): Promise<void> {
    const numbering = await getMeta<PosNumberingInfo>('numbering');
    const series = (numbering?.default_series ?? 'POS').toUpperCase();
    const state = await getMeta<NumberingState>('numbering_state');

    if (state && state.series === series && state.nextNumber <= state.rangeEnd) {
        return;
    }

    if (activeRangeClaim === null) {
        activeRangeClaim = claimRangeForSeries(token, series).finally(() => {
            activeRangeClaim = null;
        });
    }

    await activeRangeClaim;
}

/**
 * Reserva el siguiente folio local. Si no hay rango vigente (o se agotó) pide
 * uno nuevo al servidor; el número se avanza antes del push para que nunca se
 * reutilice un folio tras un fallo de red. Estando offline, el rango debe
 * haberse reclamado antes al sincronizar.
 */
export async function reserveNextFolio(token: string): Promise<{ series: string; number: number }> {
    await ensureNumberingRange(token);

    const numbering = await getMeta<PosNumberingInfo>('numbering');
    const series = (numbering?.default_series ?? 'POS').toUpperCase();
    const state = await getMeta<NumberingState>('numbering_state');

    if (!state || state.series !== series || state.nextNumber > state.rangeEnd) {
        throw new Error('No hay un rango de folios vigente. Conéctate y sincroniza la terminal.');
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
    cashSessionUuid: string | null;
    cashierUuid: string | null;
    cashierName: string | null;
    items: PosReceiptItem[];
    payments: PosReceiptPayment[];
    totals: PosSaleTotals;
    discountTotal: string;
    tipAmount: string;
    adjustmentAmount?: string;
    adjustmentReason?: string | null;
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
        cash_session_uuid: params.cashSessionUuid,
        cashier_uuid: params.cashierUuid,
        cashier_name: params.cashierName,
        status: 'queued',
        subtotal: params.totals.subtotal,
        discount_total: params.discountTotal,
        tax_total: params.totals.tax_total,
        total: params.totals.total,
        tip_amount: params.tipAmount,
        adjustment_amount: params.adjustmentAmount ?? '0.00',
        adjustment_reason: params.adjustmentReason ?? null,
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
        seq: await nextQueueSeq(),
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

type QueueItem =
    | { kind: 'sale'; seq: number; created_at: string; entry: PosOutboxEntry }
    | { kind: 'cash'; seq: number; created_at: string; event: PosCashEvent }
    | { kind: 'movement'; seq: number; created_at: string; movement: PosCashMovementLocal }
    | { kind: 'return'; seq: number; created_at: string; entry: PosReturnOutboxEntry };

function queueSeq(value: number | undefined, createdAt: string): number {
    if (typeof value === 'number' && Number.isFinite(value)) {
        return value;
    }

    const parsed = Date.parse(createdAt);

    return Number.isFinite(parsed) ? parsed : 0;
}

async function flushSaleBatch(token: string, batch: PosOutboxEntry[], outcome: FlushOutcome): Promise<void> {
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
            await db.receipts.put({
                ...entry.receipt,
                status: 'rejected',
                rejection_errors: result.errors,
            });
            await db.outbox.delete(entry.uuid);
            outcome.rejected.push({ uuid: entry.uuid, errors: result.errors, receipt: entry.receipt });
            continue;
        }

        const receipt: PosReceipt = {
            ...entry.receipt,
            status: result.sale_status === 'needs_review' ? 'needs_review' : 'accepted',
            subtotal: result.totals?.subtotal ?? entry.receipt.subtotal,
            tax_total: result.totals?.tax_total ?? entry.receipt.tax_total,
            total: result.totals?.total ?? entry.receipt.total,
            adjustment_amount: result.adjustment_amount ?? entry.receipt.adjustment_amount ?? '0.00',
            adjustment_reason: result.adjustment_reason !== undefined ? result.adjustment_reason : (entry.receipt.adjustment_reason ?? null),
            review_reasons: (result.review_reasons ?? []) as PosReviewReason[],
        };

        await db.receipts.put(receipt);
        await db.outbox.delete(entry.uuid);
        await applyLocalStock(entry);
        outcome.synced.push(receipt);
    }
}

async function flushCashEvent(token: string, event: PosCashEvent, outcome: FlushOutcome): Promise<void> {
    const response = await pushCashSessions(token, [event.payload]);
    const result = response.results[0];

    if (!result) {
        throw new Error('No se recibió respuesta para el evento de caja.');
    }

    if (result.status === 'rejected') {
        await db.cash_events.delete(event.id);
        await markCashSessionRejected(event.session_uuid, event.type, result.errors);
        outcome.cashRejected.push({ uuid: event.session_uuid, type: event.type, errors: result.errors });
        return;
    }

    if (result.session) {
        await syncLocalCashSessionFromServer(result.session);
    }

    await db.cash_events.delete(event.id);
    outcome.cashProcessed += 1;
}

async function flushCashMovement(token: string, movement: PosCashMovementLocal, outcome: FlushOutcome): Promise<void> {
    const response = await pushCashMovements(token, [
        {
            uuid: movement.uuid,
            cash_session_uuid: movement.session_uuid,
            type: movement.type,
            amount: movement.amount,
            reason: movement.reason,
            occurred_at: movement.occurred_at,
            cashier_uuid: movement.cashier_uuid,
        },
    ]);
    const result = response.results[0];

    if (!result) {
        throw new Error('No se recibió respuesta para el movimiento de caja.');
    }

    if (result.status === 'rejected') {
        await markCashMovementRejected(movement.uuid, result.errors);
        outcome.cashMovementsRejected.push({ uuid: movement.uuid, errors: result.errors });
        return;
    }

    if (result.session) {
        await syncLocalCashSessionFromServer(result.session);
    }

    await markCashMovementAccepted(movement.uuid);
    outcome.cashMovementsProcessed += 1;
}

async function flushReturn(token: string, entry: PosReturnOutboxEntry, outcome: FlushOutcome): Promise<void> {
    const response = await pushReturns(token, [entry.payload]);
    const result = response.results[0];

    if (!result) {
        throw new Error('No se recibió respuesta para la devolución.');
    }

    if (result.status === 'rejected') {
        await db.return_outbox.delete(entry.uuid);
        await markReturnRejected(entry.uuid, result.errors);
        outcome.returnsRejected.push({ uuid: entry.uuid, errors: result.errors });
        return;
    }

    const updated = result.credit_note !== null ? await markReturnSynced(entry.uuid, result.credit_note) : null;

    await db.return_outbox.delete(entry.uuid);

    if (updated !== null) {
        outcome.returnsSynced.push(updated);
    }
}

let flushChain: Promise<void> = Promise.resolve();

/**
 * Envía la cola local en orden: eventos de caja (apertura/cierre), ventas y
 * devoluciones se mezclan por secuencia para que el servidor vea apertura ->
 * ventas/devoluciones -> cierre. Las ventas aceptadas/duplicadas/needs_review
 * se guardan como recibos locales y descuentan stock local; las rechazadas se
 * eliminan del outbox y se guardan como recibos rechazados visibles en la cola.
 * Si la red falla, lo no procesado queda intacto para reintentar (idempotencia
 * por uuid en el servidor). Los vaciados se serializan: un llamador que se une
 * mientras otro vaciado está en curso espera y ejecuta una pasada nueva para
 * incluir lo que haya encolado después (nunca recibe un resultado obsoleto).
 */
export function flushOutbox(token: string): Promise<FlushOutcome> {
    const run = flushChain.then(() => flushOutboxInternal(token));
    flushChain = run.then(
        () => undefined,
        () => undefined,
    );

    return run;
}

async function flushOutboxInternal(token: string): Promise<FlushOutcome> {
    const saleEntries = await db.outbox.toArray();
    const cashEvents = await db.cash_events.toArray();
    const movementEntries = await db.cash_movements.where('status').equals('pending').toArray();
    const returnEntries = await db.return_outbox.toArray();
    const items: QueueItem[] = [
        ...saleEntries.map((entry) => ({
            kind: 'sale' as const,
            seq: queueSeq(entry.seq, entry.created_at),
            created_at: entry.created_at,
            entry,
        })),
        ...cashEvents.map((event) => ({
            kind: 'cash' as const,
            seq: queueSeq(event.seq, event.created_at),
            created_at: event.created_at,
            event,
        })),
        ...movementEntries.map((movement) => ({
            kind: 'movement' as const,
            seq: queueSeq(movement.seq, movement.occurred_at),
            created_at: movement.occurred_at,
            movement,
        })),
        ...returnEntries.map((entry) => ({
            kind: 'return' as const,
            seq: queueSeq(entry.seq, entry.created_at),
            created_at: entry.created_at,
            entry,
        })),
    ].sort((left, right) => left.seq - right.seq || left.created_at.localeCompare(right.created_at));

    const outcome: FlushOutcome = {
        synced: [],
        rejected: [],
        cashProcessed: 0,
        cashRejected: [],
        cashMovementsProcessed: 0,
        cashMovementsRejected: [],
        returnsSynced: [],
        returnsRejected: [],
    };

    for (let index = 0; index < items.length; ) {
        const item = items[index];

        if (item.kind === 'cash') {
            await flushCashEvent(token, item.event, outcome);
            index += 1;
            continue;
        }

        if (item.kind === 'movement') {
            await flushCashMovement(token, item.movement, outcome);
            index += 1;
            continue;
        }

        if (item.kind === 'return') {
            await flushReturn(token, item.entry, outcome);
            index += 1;
            continue;
        }

        const batch: PosOutboxEntry[] = [];

        while (index < items.length && items[index].kind === 'sale' && batch.length < PUSH_BATCH_SIZE) {
            batch.push((items[index] as Extract<QueueItem, { kind: 'sale' }>).entry);
            index += 1;
        }

        await flushSaleBatch(token, batch, outcome);
    }

    return outcome;
}

export function isUnauthorized(error: unknown): boolean {
    return error instanceof PosApiError && error.status === 401;
}

export function isNetworkError(error: unknown): boolean {
    return error instanceof PosApiError && error.status === 0;
}
