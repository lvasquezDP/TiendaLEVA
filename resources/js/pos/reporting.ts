import { paymentMethodLabel } from '@/lib/sales';
import { db } from './db';
import { getPendingQueueSummary, type PendingQueueSummary } from './sales';
import type { PosReceipt, PosSyncStatus } from './types';

export interface LocalSaleEntry {
    uuid: string;
    folio: string;
    sold_at: string;
    source: 'receipt' | 'queued';
    receipt: PosReceipt;
}

export interface DashboardPaymentMethod {
    method: string;
    label: string;
    amount: number;
}

export interface DashboardLowStockRow {
    product_uuid: string;
    name: string;
    sku: string;
    quantity: number;
    min_quantity: number;
    out_of_stock: boolean;
}

export interface DashboardTopProduct {
    product_uuid: string;
    name: string;
    quantity: number;
}

export interface DashboardRecentSale {
    uuid: string;
    folio: string;
    sold_at: string;
    total: string;
    status: PosReceipt['status'];
    payment_labels: string[];
}

export interface DashboardData {
    dateKey: string;
    salesCount: number;
    salesTotal: number;
    tipsTotal: number;
    averageTicket: number;
    paymentMethods: DashboardPaymentMethod[];
    lowStock: DashboardLowStockRow[];
    topProducts: DashboardTopProduct[];
    recentSales: DashboardRecentSale[];
    queue: PendingQueueSummary;
}

export interface DashboardSessionInfo {
    mode: 'open' | 'closed' | 'none';
    openingAmount?: string;
    expectedAmount?: number;
    countedAmount?: string | null;
    difference?: string | null;
    openedAt?: string | null;
    closedAt?: string | null;
    openedByName?: string | null;
    closedByName?: string | null;
    syncStatus?: string;
    syncError?: string | null;
}

export interface DashboardShellInfo {
    online: boolean;
    syncStatus: PosSyncStatus;
    cashierName: string | null;
    cashierRoleLabel: string | null;
    cashierUnlocked: boolean;
    session: DashboardSessionInfo;
}

function timeZoneOrDefault(timeZone: string | null | undefined): string {
    if (timeZone && timeZone.trim() !== '') {
        try {
            new Intl.DateTimeFormat('en-CA', { timeZone }).format(new Date());
            return timeZone;
        } catch {
            // Zona inválida en el dispositivo: se usa la del navegador.
        }
    }

    return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
}

export function dateKeyInTimeZone(value: string | Date, timeZone?: string | null): string {
    const date = value instanceof Date ? value : new Date(value);

    if (!Number.isFinite(date.getTime())) {
        return '';
    }

    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: timeZoneOrDefault(timeZone),
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(date);

    const year = parts.find((part) => part.type === 'year')?.value ?? '';
    const month = parts.find((part) => part.type === 'month')?.value ?? '';
    const day = parts.find((part) => part.type === 'day')?.value ?? '';

    return `${year}-${month}-${day}`;
}

export function todayKey(timeZone?: string | null): string {
    return dateKeyInTimeZone(new Date(), timeZone);
}

export function daysAgoKey(days: number, timeZone?: string | null): string {
    const target = new Date();
    target.setDate(target.getDate() - days);

    return dateKeyInTimeZone(target, timeZone);
}

/**
 * Historial local de la terminal: recibos guardados en Dexie más ventas aún
 * pendientes en el outbox (sin duplicar UUIDs).
 */
export async function getLocalSaleEntries(): Promise<LocalSaleEntry[]> {
    const [receipts, outbox] = await Promise.all([db.receipts.toArray(), db.outbox.toArray()]);
    const entries = new Map<string, LocalSaleEntry>();

    for (const receipt of receipts) {
        entries.set(receipt.uuid, {
            uuid: receipt.uuid,
            folio: receipt.folio,
            sold_at: receipt.sold_at,
            source: 'receipt',
            receipt,
        });
    }

    for (const entry of outbox) {
        if (!entries.has(entry.uuid)) {
            entries.set(entry.uuid, {
                uuid: entry.uuid,
                folio: entry.receipt.folio,
                sold_at: entry.receipt.sold_at,
                source: 'queued',
                receipt: { ...entry.receipt, status: 'queued' },
            });
        }
    }

    return Array.from(entries.values()).sort((left, right) => right.sold_at.localeCompare(left.sold_at));
}

export async function getDashboardData(params: { warehouseUuid: string | null; timeZone?: string | null; now?: Date }): Promise<DashboardData> {
    const timeZone = params.timeZone ?? null;
    const dateKey = dateKeyInTimeZone(params.now ?? new Date(), timeZone);
    const [entries, queue, products, stocks] = await Promise.all([
        getLocalSaleEntries(),
        getPendingQueueSummary(),
        db.products.toArray(),
        params.warehouseUuid ? db.stocks.where('warehouse_uuid').equals(params.warehouseUuid).toArray() : Promise.resolve([]),
    ]);

    const todaySales = entries.filter(
        (entry) => entry.receipt.status !== 'rejected' && dateKeyInTimeZone(entry.receipt.sold_at, timeZone) === dateKey,
    );
    const productMap = new Map(products.map((product) => [product.uuid, product]));

    let salesTotal = 0;
    let tipsTotal = 0;
    const methodTotals = new Map<string, { method: string; label: string; amount: number }>();
    const productTotals = new Map<string, { product_uuid: string; name: string; quantity: number }>();

    for (const entry of todaySales) {
        const receipt = entry.receipt;
        salesTotal += Number(receipt.total) || 0;
        tipsTotal += Number(receipt.tip_amount ?? 0) || 0;

        for (const payment of receipt.payments) {
            const method = payment.method.toLowerCase();
            const current = methodTotals.get(method) ?? {
                method,
                label: paymentMethodLabel(method),
                amount: 0,
            };
            current.amount += Number(payment.amount) || 0;
            methodTotals.set(method, current);
        }

        for (const item of receipt.items) {
            const key = item.product_uuid ?? `name:${item.product_name}`;
            const current = productTotals.get(key) ?? {
                product_uuid: item.product_uuid ?? key,
                name: item.product_name,
                quantity: 0,
            };
            current.quantity += Number(item.quantity) || 0;
            productTotals.set(key, current);
        }
    }

    const paymentMethods = Array.from(methodTotals.values())
        .map((row) => ({ ...row, amount: Math.round((row.amount + Number.EPSILON) * 100) / 100 }))
        .sort((left, right) => right.amount - left.amount);

    const topProducts = Array.from(productTotals.values())
        .map((row) => ({ ...row, quantity: Math.round((row.quantity + Number.EPSILON) * 1000) / 1000 }))
        .sort((left, right) => right.quantity - left.quantity)
        .slice(0, 5);

    const lowStock: DashboardLowStockRow[] = [];

    for (const stock of stocks) {
        const product = productMap.get(stock.product_uuid);

        if (!product || !product.is_active || !product.track_stock) {
            continue;
        }

        const quantity = Number(stock.quantity);
        const minQuantity = Number(stock.min_quantity);

        if (minQuantity > 0 && quantity <= minQuantity) {
            lowStock.push({
                product_uuid: product.uuid,
                name: product.name,
                sku: product.sku,
                quantity,
                min_quantity: minQuantity,
                out_of_stock: quantity <= 0,
            });
        }
    }

    lowStock.sort((left, right) => {
        if (left.out_of_stock !== right.out_of_stock) {
            return left.out_of_stock ? -1 : 1;
        }

        return left.quantity - right.quantity || left.name.localeCompare(right.name, 'es');
    });

    const recentSales: DashboardRecentSale[] = todaySales
        .slice()
        .sort((left, right) => right.sold_at.localeCompare(left.sold_at))
        .slice(0, 6)
        .map((entry) => ({
            uuid: entry.uuid,
            folio: entry.folio,
            sold_at: entry.receipt.sold_at,
            total: entry.receipt.total,
            status: entry.receipt.status,
            payment_labels: Array.from(new Set(entry.receipt.payments.map((payment) => paymentMethodLabel(payment.method)))),
        }));

    return {
        dateKey,
        salesCount: todaySales.length,
        salesTotal: Math.round((salesTotal + Number.EPSILON) * 100) / 100,
        tipsTotal: Math.round((tipsTotal + Number.EPSILON) * 100) / 100,
        averageTicket: todaySales.length > 0 ? Math.round((salesTotal / todaySales.length + Number.EPSILON) * 100) / 100 : 0,
        paymentMethods,
        lowStock,
        topProducts,
        recentSales,
        queue,
    };
}
