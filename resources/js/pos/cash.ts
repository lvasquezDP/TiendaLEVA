import { db, getMeta, nextQueueSeq, removeMeta, setMeta, type PosCashMovementLocal } from './db';
import type { PosCashMovementType, PosCashSessionEventPayload, PosCashSessionLocal, PosCashSessionPayload } from './types';

const CASH_SESSION_KEY = 'cash_session';
const CASH_SESSION_ERROR_KEY = 'cash_session_error';

export function roundMoney(value: number): number {
    return Math.round((value + Number.EPSILON) * 100) / 100;
}

export function moneyString(value: number): string {
    return roundMoney(value).toFixed(2);
}

function parseMoney(value: string): number {
    const parsed = Number(String(value).replace(',', '.'));
    return Number.isFinite(parsed) ? roundMoney(parsed) : 0;
}

export async function getLocalCashSession(): Promise<PosCashSessionLocal | null> {
    return (await getMeta<PosCashSessionLocal>(CASH_SESSION_KEY)) ?? null;
}

export async function enqueueCashEvent(payload: PosCashSessionEventPayload): Promise<void> {
    const seq = await nextQueueSeq();

    await db.cash_events.put({
        id: crypto.randomUUID(),
        session_uuid: payload.uuid,
        type: payload.type,
        created_at: new Date().toISOString(),
        seq,
        payload,
    });
}

export async function openLocalCashSession(
    openingAmount: string,
    cashierUuid: string | null = null,
    cashierName: string | null = null,
): Promise<PosCashSessionLocal> {
    const openedAt = new Date().toISOString();
    const amount = moneyString(parseMoney(openingAmount));

    const session: PosCashSessionLocal = {
        uuid: crypto.randomUUID(),
        status: 'open',
        opening_amount: amount,
        opened_at: openedAt,
        opened_by_name: cashierName,
        sync_status: 'pending',
        sync_error: null,
    };

    await setMeta(CASH_SESSION_KEY, session);
    await removeMeta(CASH_SESSION_ERROR_KEY);

    await enqueueCashEvent({
        uuid: session.uuid,
        type: 'opened',
        opened_at: openedAt,
        opening_amount: amount,
        cashier_uuid: cashierUuid,
    });

    return session;
}

export async function calculateCashSalesTotal(sessionUuid: string): Promise<number> {
    const receipts = await db.receipts.filter((receipt) => receipt.cash_session_uuid === sessionUuid).toArray();
    const queued = await db.outbox.filter((entry) => entry.payload.cash_session_uuid === sessionUuid).toArray();
    const refunds = await db.credit_notes
        .filter((note) => note.cash_session_uuid === sessionUuid && note.refund_method === 'cash' && note.status !== 'rejected')
        .toArray();

    let total = 0;

    for (const receipt of receipts) {
        for (const payment of receipt.payments) {
            if (payment.method === 'cash') {
                total += Number(payment.amount);
            }
        }
    }

    for (const entry of queued) {
        for (const payment of entry.payload.payments) {
            if (payment.method === 'cash') {
                total += Number(payment.amount);
            }
        }
    }

    for (const refund of refunds) {
        total -= Number(refund.refund_amount);
    }

    return roundMoney(total);
}

export function cashMovementTypeLabel(type: PosCashMovementType): string {
    switch (type) {
        case 'withdrawal':
            return 'Retiro';
        case 'deposit':
            return 'Depósito';
        case 'adjustment':
            return 'Ajuste';
    }
}

/**
 * Efecto firmado del movimiento sobre el efectivo esperado. Retiros restan
 * (monto positivo), depósitos suman (monto positivo) y ajustes usan el signo
 * del monto capturado. Debe coincidir con CashMovement::effectAmount en PHP.
 */
export function cashMovementEffect(type: PosCashMovementType, amount: string | number): number {
    const raw = typeof amount === 'string' ? amount.replace(',', '.') : amount;
    const value = roundMoney(Number(raw));

    if (!Number.isFinite(value)) {
        return 0;
    }

    if (type === 'withdrawal') {
        return roundMoney(-Math.abs(value));
    }

    if (type === 'deposit') {
        return roundMoney(Math.abs(value));
    }

    return value;
}

export async function getLocalCashMovements(sessionUuid: string): Promise<PosCashMovementLocal[]> {
    const rows = await db.cash_movements.where('session_uuid').equals(sessionUuid).toArray();

    return rows.sort((left, right) => left.seq - right.seq || left.occurred_at.localeCompare(right.occurred_at));
}

export async function calculateCashMovementsTotal(sessionUuid: string): Promise<number> {
    const rows = await db.cash_movements
        .where('session_uuid')
        .equals(sessionUuid)
        .filter((movement) => movement.status !== 'rejected')
        .toArray();

    return roundMoney(rows.reduce((total, movement) => total + cashMovementEffect(movement.type, movement.amount), 0));
}

export async function createLocalCashMovement(params: {
    sessionUuid: string;
    type: PosCashMovementType;
    amount: string;
    reason: string;
    cashierUuid: string;
    cashierName: string;
}): Promise<PosCashMovementLocal> {
    const rawAmount = Number(params.amount.trim().replace(',', '.'));

    if (!Number.isFinite(rawAmount)) {
        throw new Error('El monto del movimiento no es válido.');
    }

    let amount = roundMoney(rawAmount);
    const reason = params.reason.trim();

    if (params.type === 'withdrawal' || params.type === 'deposit') {
        if (amount <= 0) {
            throw new Error('El monto debe ser mayor que cero.');
        }

        amount = Math.abs(amount);
    } else if (Math.abs(amount) < 0.005) {
        throw new Error('El ajuste no puede ser cero.');
    }

    if (reason === '') {
        throw new Error('El motivo del movimiento es obligatorio.');
    }

    const occurredAt = new Date().toISOString();
    const seq = await nextQueueSeq();
    const movement: PosCashMovementLocal = {
        uuid: crypto.randomUUID(),
        session_uuid: params.sessionUuid,
        type: params.type,
        amount: moneyString(amount),
        reason: reason.slice(0, 255),
        occurred_at: occurredAt,
        cashier_uuid: params.cashierUuid,
        cashier_name: params.cashierName,
        status: 'pending',
        error: null,
        seq,
    };

    await db.cash_movements.put(movement);

    return movement;
}

export async function markCashMovementAccepted(uuid: string): Promise<void> {
    const movement = await db.cash_movements.get(uuid);

    if (movement === undefined) {
        return;
    }

    await db.cash_movements.put({
        ...movement,
        status: 'accepted',
        error: null,
    });
}

export async function markCashMovementRejected(uuid: string, errors: string[]): Promise<void> {
    const movement = await db.cash_movements.get(uuid);

    if (movement === undefined) {
        return;
    }

    await db.cash_movements.put({
        ...movement,
        status: 'rejected',
        error: errors.join(' ') || 'El servidor rechazó el movimiento de caja.',
    });
}

export async function calculateExpectedCash(session: PosCashSessionLocal): Promise<number> {
    return roundMoney(
        parseMoney(session.opening_amount) +
            (await calculateCashSalesTotal(session.uuid)) +
            (await calculateCashMovementsTotal(session.uuid)),
    );
}

export async function closeLocalCashSession(
    session: PosCashSessionLocal,
    countedAmount: string,
    notes: string,
    cashierUuid: string | null = null,
    cashierName: string | null = null,
): Promise<PosCashSessionLocal> {
    const expected = await calculateExpectedCash(session);
    const counted = roundMoney(parseMoney(countedAmount));
    const closedAt = new Date().toISOString();
    const trimmedNotes = notes.trim();

    const closed: PosCashSessionLocal = {
        ...session,
        status: 'closed',
        expected_amount: moneyString(expected),
        counted_amount: moneyString(counted),
        difference: moneyString(counted - expected),
        closed_at: closedAt,
        closed_by_name: cashierName,
        notes: trimmedNotes !== '' ? trimmedNotes : null,
        sync_status: 'pending',
        sync_error: null,
    };

    await setMeta(CASH_SESSION_KEY, closed);

    await enqueueCashEvent({
        uuid: session.uuid,
        type: 'closed',
        closed_at: closedAt,
        counted_amount: closed.counted_amount ?? undefined,
        cashier_uuid: cashierUuid,
        notes: closed.notes ?? null,
    });

    return closed;
}

function localFromServer(server: PosCashSessionPayload, syncStatus: PosCashSessionLocal['sync_status'] = 'synced'): PosCashSessionLocal {
    return {
        uuid: server.uuid,
        status: server.status,
        opening_amount: server.opening_amount,
        opened_at: server.opened_at ?? new Date().toISOString(),
        expected_amount: server.expected_amount,
        counted_amount: server.counted_amount,
        closed_at: server.closed_at,
        notes: server.notes,
        difference: server.difference,
        opened_by_name: server.opened_by?.name ?? null,
        closed_by_name: server.closed_by?.name ?? null,
        sync_status: syncStatus,
        sync_error: null,
    };
}

export async function syncLocalCashSessionFromServer(server: PosCashSessionPayload): Promise<void> {
    const local = await getLocalCashSession();

    if (!local || local.uuid !== server.uuid) {
        return;
    }

    await setMeta(CASH_SESSION_KEY, localFromServer(server));
}

export async function markCashSessionRejected(sessionUuid: string, type: string, errors: string[]): Promise<void> {
    const message = errors.join(' ') || 'El servidor rechazó el evento de caja.';
    const local = await getLocalCashSession();

    if (type === 'opened') {
        if (local?.uuid === sessionUuid) {
            await removeMeta(CASH_SESSION_KEY);
        }

        await setMeta(CASH_SESSION_ERROR_KEY, message);
        return;
    }

    if (local?.uuid === sessionUuid) {
        await setMeta(CASH_SESSION_KEY, {
            ...local,
            sync_status: 'rejected',
            sync_error: message,
        });
    }
}

export async function adoptServerCashSession(server: PosCashSessionPayload | null | undefined): Promise<void> {
    if (!server) {
        return;
    }

    const local = await getLocalCashSession();

    if (!local) {
        await setMeta(CASH_SESSION_KEY, localFromServer(server));
        await removeMeta(CASH_SESSION_ERROR_KEY);
        return;
    }

    if (local.uuid === server.uuid && local.status === server.status && local.sync_status !== 'synced') {
        await setMeta(CASH_SESSION_KEY, localFromServer(server));
        return;
    }

    if (local.uuid !== server.uuid && local.sync_status === 'synced') {
        await setMeta(CASH_SESSION_KEY, localFromServer(server));
        await removeMeta(CASH_SESSION_ERROR_KEY);
    }
}

export async function clearClosedLocalCashSession(): Promise<void> {
    const local = await getLocalCashSession();

    if (local?.status === 'closed') {
        await removeMeta(CASH_SESSION_KEY);
    }

    await removeMeta(CASH_SESSION_ERROR_KEY);
}

export async function getCashSessionError(): Promise<string | null> {
    return (await getMeta<string>(CASH_SESSION_ERROR_KEY)) ?? null;
}
