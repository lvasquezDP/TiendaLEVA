import { db, getMeta, setMeta } from './db';

export const RECEIPT_RETENTION_DAYS = 30;

export interface StorageStatus {
    persisted: boolean | null;
    usage: number | null;
    quota: number | null;
}

export async function purgeOldReceipts(days = RECEIPT_RETENTION_DAYS): Promise<number> {
    const cutoff = Date.now() - days * 24 * 60 * 60 * 1000;
    const receipts = await db.receipts.toArray();
    const toDelete = receipts.filter((receipt) => {
        const soldAt = Date.parse(receipt.sold_at);

        return Number.isFinite(soldAt) && soldAt < cutoff;
    }).map((receipt) => receipt.uuid);

    if (toDelete.length > 0) {
        await db.receipts.bulkDelete(toDelete);
    }

    return toDelete.length;
}

export async function purgeRejectedReceipts(): Promise<number> {
    const rejected = await db.receipts.filter((receipt) => receipt.status === 'rejected').toArray();
    const uuids = rejected.map((receipt) => receipt.uuid);

    if (uuids.length > 0) {
        await db.receipts.bulkDelete(uuids);
    }

    return uuids.length;
}

export async function dismissReceipt(uuid: string): Promise<void> {
    await db.receipts.delete(uuid);
}

export async function requestPersistentStorage(): Promise<boolean> {
    try {
        if (typeof navigator !== 'undefined' && navigator.storage?.persisted && (await navigator.storage.persisted())) {
            await setMeta('storage_persisted', true);

            return true;
        }

        if (typeof navigator !== 'undefined' && navigator.storage?.persist) {
            const persisted = await navigator.storage.persist();
            await setMeta('storage_persisted', persisted);

            return persisted;
        }
    } catch {
        // El navegador puede denegar la persistencia; el POS sigue usando IndexedDB normal.
    }

    const stored = await getMeta<boolean>('storage_persisted');

    return stored === true;
}

export async function getStorageStatus(): Promise<StorageStatus> {
    let persisted: boolean | null = (await getMeta<boolean>('storage_persisted')) ?? null;
    let usage: number | null = null;
    let quota: number | null = null;

    try {
        if (typeof navigator !== 'undefined' && navigator.storage?.persisted) {
            persisted = await navigator.storage.persisted();
        }

        if (typeof navigator !== 'undefined' && navigator.storage?.estimate) {
            const estimate = await navigator.storage.estimate();
            usage = estimate.usage ?? null;
            quota = estimate.quota ?? null;
        }
    } catch {
        // Sin Storage API disponible.
    }

    return { persisted, usage, quota };
}
