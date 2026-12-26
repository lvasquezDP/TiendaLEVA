import Dexie, { type Table } from 'dexie';
import type {
    PosBranch,
    PosCashier,
    PosCashMovementType,
    PosCashSessionEventPayload,
    PosCashSessionEventType,
    PosCategory,
    PosCreditNoteLocal,
    PosProduct,
    PosReceipt,
    PosReturnPayload,
    PosSalePayload,
    PosStock,
    PosTax,
    PosWarehouse,
} from './types';

export interface PosMetaRow {
    key: string;
    value: unknown;
}

export interface PosOutboxEntry {
    uuid: string;
    created_at: string;
    seq?: number;
    payload: PosSalePayload;
    receipt: PosReceipt;
}

export interface PosCashEvent {
    id: string;
    session_uuid: string;
    type: PosCashSessionEventType;
    created_at: string;
    seq: number;
    payload: PosCashSessionEventPayload;
}

export interface PosReturnOutboxEntry {
    uuid: string;
    created_at: string;
    seq: number;
    payload: PosReturnPayload;
}

export interface PosProductImageRow {
    product_uuid: string;
    url: string;
    blob: Blob;
    size: number;
    last_access_at: number;
}

export interface PosCashMovementLocal {
    uuid: string;
    session_uuid: string;
    type: PosCashMovementType;
    amount: string;
    reason: string;
    occurred_at: string;
    cashier_uuid: string;
    cashier_name: string;
    status: 'pending' | 'accepted' | 'rejected';
    error?: string | null;
    seq: number;
}

export class PosDatabase extends Dexie {
    products!: Table<PosProduct, string>;
    categories!: Table<PosCategory, string>;
    taxes!: Table<PosTax, string>;
    branches!: Table<PosBranch, string>;
    warehouses!: Table<PosWarehouse, string>;
    stocks!: Table<PosStock, string>;
    cashiers!: Table<PosCashier, string>;
    outbox!: Table<PosOutboxEntry, string>;
    receipts!: Table<PosReceipt, string>;
    cash_events!: Table<PosCashEvent, string>;
    credit_notes!: Table<PosCreditNoteLocal, string>;
    return_outbox!: Table<PosReturnOutboxEntry, string>;
    cash_movements!: Table<PosCashMovementLocal, string>;
    product_images!: Table<PosProductImageRow, string>;
    meta!: Table<PosMetaRow, string>;

    constructor() {
        super('tiendaleva_pos');
        this.version(1).stores({
            products: 'uuid, sku, barcode, name, category_uuid, tax_uuid',
            categories: 'uuid, name',
            taxes: 'uuid',
            branches: 'uuid',
            warehouses: 'uuid, branch_uuid',
            stocks: 'uuid, product_uuid, warehouse_uuid',
            meta: 'key',
        });
        this.version(2).stores({
            products: 'uuid, sku, barcode, name, category_uuid, tax_uuid',
            categories: 'uuid, name',
            taxes: 'uuid',
            branches: 'uuid',
            warehouses: 'uuid, branch_uuid',
            stocks: 'uuid, product_uuid, warehouse_uuid',
            outbox: 'uuid, created_at',
            receipts: 'uuid, folio, sold_at',
            meta: 'key',
        });
        this.version(3).stores({
            cash_events: 'id, session_uuid, type, created_at, seq',
        });
        this.version(4).stores({
            cashiers: 'uuid, name, role',
        });
        this.version(5).stores({
            credit_notes: 'uuid, sale_uuid, status, returned_at',
            return_outbox: 'uuid, created_at, seq',
        });
        this.version(6).stores({
            cash_movements: 'uuid, session_uuid, status, occurred_at, seq',
        });
        this.version(7).stores({
            product_images: 'product_uuid, url, last_access_at',
        });
    }
}

export const db = new PosDatabase();

export async function getMeta<T>(key: string): Promise<T | undefined> {
    const row = await db.meta.get(key);
    return row?.value as T | undefined;
}

export async function setMeta(key: string, value: unknown): Promise<void> {
    await db.meta.put({ key, value });
}

export async function removeMeta(...keys: string[]): Promise<void> {
    await db.meta.bulkDelete(keys);
}

/**
 * Secuencia monotónica local para ordenar ventas y eventos de caja en una sola
 * cola de envío (apertura -> ventas -> cierre). Usa la hora actual como base
 * para seguir siendo comparable con entradas antiguas sin `seq`.
 */
export async function nextQueueSeq(): Promise<number> {
    return db.transaction('rw', db.meta, async () => {
        const row = await db.meta.get('queue_seq');
        const previous = Number(row?.value ?? 0);
        const next = Math.max(previous, Date.now()) + 1;

        await db.meta.put({ key: 'queue_seq', value: next });

        return next;
    });
}

export async function clearDeviceSession(): Promise<void> {
    await removeMeta('token', 'device', 'numbering', 'numbering_state', 'cursor', 'last_sync_at');
    await db.product_images.clear();
}
