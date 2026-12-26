import { db, getMeta } from './db';
import type { PosProduct } from './types';

export const POS_IMAGE_CACHE_MAX_ENTRIES = 300;
export const POS_IMAGE_CACHE_MAX_BYTES = 20 * 1024 * 1024;

interface ResolvedImage {
    key: string;
    url: string;
}

const resolved = new Map<string, ResolvedImage | null>();
const pending = new Map<string, Promise<string | null>>();
const listeners = new Map<string, Set<() => void>>();

function imageKey(product: PosProduct): string {
    return product.image_thumb_url ?? '';
}

function notify(productUuid: string): void {
    listeners.get(productUuid)?.forEach((listener) => listener());
}

export function subscribeProductImage(productUuid: string, listener: () => void): () => void {
    const set = listeners.get(productUuid) ?? new Set<() => void>();
    set.add(listener);
    listeners.set(productUuid, set);

    return () => {
        set.delete(listener);
        if (set.size === 0) {
            listeners.delete(productUuid);
        }
    };
}

export function getCachedProductImage(product: PosProduct): string | null {
    const entry = resolved.get(product.uuid);

    if (!entry || entry.key !== imageKey(product)) {
        return null;
    }

    return entry.url;
}

function remember(productUuid: string, key: string, blob: Blob): string {
    const existing = resolved.get(productUuid);
    if (existing && existing.key === key) {
        return existing.url;
    }

    if (existing) {
        URL.revokeObjectURL(existing.url);
    }

    const url = URL.createObjectURL(blob);
    resolved.set(productUuid, { key, url });
    notify(productUuid);

    return url;
}

async function pruneImageCache(protectedUuid: string): Promise<void> {
    const rows = await db.product_images.orderBy('last_access_at').toArray();
    let totalBytes = rows.reduce((sum, row) => sum + row.size, 0);
    let totalCount = rows.length;

    for (const row of rows) {
        if (totalCount <= POS_IMAGE_CACHE_MAX_ENTRIES && totalBytes <= POS_IMAGE_CACHE_MAX_BYTES) {
            break;
        }

        if (row.product_uuid === protectedUuid) {
            continue;
        }

        await db.product_images.delete(row.product_uuid);
        totalCount -= 1;
        totalBytes -= row.size;
    }
}

export async function loadProductImage(product: PosProduct): Promise<string | null> {
    const key = imageKey(product);

    if (key === '') {
        resolved.delete(product.uuid);
        return null;
    }

    const cachedMemory = resolved.get(product.uuid);
    if (cachedMemory !== undefined) {
        if (cachedMemory?.key === key) {
            return cachedMemory.url;
        }
        if (cachedMemory !== null) {
            URL.revokeObjectURL(cachedMemory.url);
        }
    }

    const stored = await db.product_images.get(product.uuid);
    if (stored && stored.url === key) {
        await db.product_images.update(product.uuid, { last_access_at: Date.now() });
        return remember(product.uuid, key, stored.blob);
    }

    if (stored) {
        await db.product_images.delete(product.uuid);
    }

    const pendingKey = `${product.uuid}:${key}`;
    const existingRequest = pending.get(pendingKey);
    if (existingRequest) {
        return existingRequest;
    }

    const request = (async () => {
        try {
            const token = await getMeta<string>('token');
            if (!token) {
                return null;
            }

            const response = await fetch(product.image_thumb_url as string, {
                headers: {
                    Authorization: `Bearer ${token}`,
                    Accept: 'image/*',
                },
            });

            if (!response.ok) {
                return null;
            }

            const blob = await response.blob();
            if (!blob.type.startsWith('image/') || blob.size === 0) {
                return null;
            }

            await db.transaction('rw', db.product_images, async () => {
                await db.product_images.put({
                    product_uuid: product.uuid,
                    url: key,
                    blob,
                    size: blob.size,
                    last_access_at: Date.now(),
                });
                await pruneImageCache(product.uuid);
            });

            return remember(product.uuid, key, blob);
        } catch {
            return null;
        } finally {
            pending.delete(pendingKey);
        }
    })();

    pending.set(pendingKey, request);

    return request;
}

/**
 * Elimina miniaturas en caché que ya no corresponden al catálogo actual o que
 * cambiaron de URL (por ejemplo al reemplazar la imagen de un producto).
 */
export async function reconcileProductImageCache(products: PosProduct[]): Promise<void> {
    const byUuid = new Map(products.map((product) => [product.uuid, product]));
    const rows = await db.product_images.toArray();

    for (const row of rows) {
        const product = byUuid.get(row.product_uuid);
        const currentKey = product?.image_thumb_url ?? '';

        if (!product || currentKey !== row.url) {
            await db.product_images.delete(row.product_uuid);
            const memory = resolved.get(row.product_uuid);
            if (memory) {
                URL.revokeObjectURL(memory.url);
            }
            resolved.delete(row.product_uuid);
        }
    }

    for (const product of products) {
        if (!product.image_thumb_url) {
            const memory = resolved.get(product.uuid);
            if (memory) {
                URL.revokeObjectURL(memory.url);
            }
            resolved.delete(product.uuid);
        }
    }
}

export async function clearProductImageCache(): Promise<void> {
    resolved.forEach((entry) => {
        if (entry) {
            URL.revokeObjectURL(entry.url);
        }
    });
    resolved.clear();
    pending.clear();
    await db.product_images.clear();
}
