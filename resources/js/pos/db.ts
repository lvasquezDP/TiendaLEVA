import Dexie, { type Table } from 'dexie';
import type { PosBranch, PosCategory, PosProduct, PosReceipt, PosSalePayload, PosStock, PosTax, PosWarehouse } from './types';

export interface PosMetaRow {
    key: string;
    value: unknown;
}

export interface PosOutboxEntry {
    uuid: string;
    created_at: string;
    payload: PosSalePayload;
    receipt: PosReceipt;
}

export class PosDatabase extends Dexie {
    products!: Table<PosProduct, string>;
    categories!: Table<PosCategory, string>;
    taxes!: Table<PosTax, string>;
    branches!: Table<PosBranch, string>;
    warehouses!: Table<PosWarehouse, string>;
    stocks!: Table<PosStock, string>;
    outbox!: Table<PosOutboxEntry, string>;
    receipts!: Table<PosReceipt, string>;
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

export async function clearDeviceSession(): Promise<void> {
    await removeMeta('token', 'device', 'numbering', 'cursor', 'last_sync_at');
}
