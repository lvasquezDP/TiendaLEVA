import { pullChanges } from './api';
import { db, getMeta, setMeta } from './db';
import { reconcileProductImageCache } from './images';
import type { SyncPullResponse } from './types';

const MAX_PAGES = 500;

export interface SyncSummary {
    pages: number;
    records: number;
    serverTime: string;
}

function countRecords(response: SyncPullResponse): number {
    const changed = Object.values(response.changes).reduce((total, rows) => total + (rows?.length ?? 0), 0);
    return changed + response.deleted.length;
}

async function applyPage(response: SyncPullResponse): Promise<void> {
    await db.transaction(
        'rw',
        [db.products, db.categories, db.taxes, db.branches, db.warehouses, db.stocks, db.cashiers, db.product_images],
        async () => {
            if (response.changes.products?.length) {
                await db.products.bulkPut(response.changes.products);
            }

            if (response.changes.categories?.length) {
                await db.categories.bulkPut(response.changes.categories);
            }

            if (response.changes.taxes?.length) {
                await db.taxes.bulkPut(response.changes.taxes);
            }

            if (response.changes.branches?.length) {
                await db.branches.bulkPut(response.changes.branches);
            }

            if (response.changes.warehouses?.length) {
                await db.warehouses.bulkPut(response.changes.warehouses);
            }

            if (response.changes.stocks?.length) {
                await db.stocks.bulkPut(response.changes.stocks);
            }

            if (response.changes.cashiers?.length) {
                await db.cashiers.bulkPut(response.changes.cashiers);
            }

            for (const tombstone of response.deleted) {
                switch (tombstone.resource) {
                    case 'products':
                        await db.products.delete(tombstone.uuid);
                        await db.stocks.where('product_uuid').equals(tombstone.uuid).delete();
                        await db.product_images.delete(tombstone.uuid);
                        break;
                    case 'categories':
                        await db.categories.delete(tombstone.uuid);
                        break;
                    case 'taxes':
                        await db.taxes.delete(tombstone.uuid);
                        break;
                    case 'branches':
                        await db.branches.delete(tombstone.uuid);
                        break;
                    case 'warehouses':
                        await db.warehouses.delete(tombstone.uuid);
                        break;
                    case 'stocks':
                        await db.stocks.delete(tombstone.uuid);
                        break;
                    case 'cashiers':
                        await db.cashiers.delete(tombstone.uuid);
                        break;
                    default:
                        break;
                }
            }
        },
    );

    await reconcileProductImageCache(await db.products.toArray());
}

/**
 * Pull incremental del catálogo y stock. El cursor local solo avanza cuando se
 * completa la pasada (has_more=false); si una página falla, la siguiente
 * ejecución repite desde el último cursor guardado (bulkPut es idempotente).
 */
export async function syncCatalog(token: string): Promise<SyncSummary> {
    let cursor = (await getMeta<string>('cursor')) ?? null;
    let pages = 0;
    let records = 0;
    let serverTime = '';
    let hasMore = true;

    while (hasMore && pages < MAX_PAGES) {
        const response = await pullChanges(token, cursor);

        await applyPage(response);

        pages += 1;
        records += countRecords(response);
        serverTime = response.server_time;
        hasMore = response.has_more;

        if (hasMore) {
            cursor = response.cursor;
        } else {
            await setMeta('cursor', response.cursor);
            await setMeta('last_sync_at', response.server_time);
        }
    }

    if (hasMore) {
        throw new Error('La sincronización superó el límite de páginas. Vuelve a intentarlo.');
    }

    return { pages, records, serverTime };
}
