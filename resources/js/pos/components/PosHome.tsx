import { RefreshCw, Search, Unplug } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { db } from '../db';
import type { PosDeviceInfo, PosProduct } from '../types';

export interface PosSyncStatus {
    status: 'idle' | 'syncing' | 'error';
    message?: string;
    lastSyncAt?: string | null;
}

interface PosHomeProps {
    tenantName: string;
    device: PosDeviceInfo;
    currency: string;
    online: boolean;
    syncStatus: PosSyncStatus;
    refreshKey: number;
    onSync: () => void;
    onUnpair: () => void;
}

function formatDateTime(iso: string | null | undefined): string {
    if (!iso) {
        return 'Nunca';
    }

    return new Intl.DateTimeFormat('es', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(iso));
}

export default function PosHome({ tenantName, device, currency, online, syncStatus, refreshKey, onSync, onUnpair }: PosHomeProps) {
    const [products, setProducts] = useState<PosProduct[]>([]);
    const [stockByProduct, setStockByProduct] = useState<Record<string, string>>({});
    const [search, setSearch] = useState('');
    const [loading, setLoading] = useState(true);

    const money = useMemo(
        () =>
            new Intl.NumberFormat('es', {
                style: 'currency',
                currency: device.tenant.currency ?? currency ?? 'MXN',
                minimumFractionDigits: 2,
            }),
        [currency, device.tenant.currency],
    );

    useEffect(() => {
        let cancelled = false;

        (async () => {
            setLoading(true);

            const allProducts = await db.products.orderBy('name').toArray();
            const warehouseUuid = device.warehouse.uuid;
            const stocks = warehouseUuid ? await db.stocks.where('warehouse_uuid').equals(warehouseUuid).toArray() : [];
            const stockMap: Record<string, string> = {};

            for (const stock of stocks) {
                stockMap[stock.product_uuid] = stock.quantity;
            }

            if (!cancelled) {
                setProducts(allProducts);
                setStockByProduct(stockMap);
                setLoading(false);
            }
        })();

        return () => {
            cancelled = true;
        };
    }, [device.warehouse.uuid, refreshKey]);

    const filtered = useMemo(() => {
        const term = search.trim().toLowerCase();

        return products.filter((product) => {
            if (!product.is_active) {
                return false;
            }

            if (term === '') {
                return true;
            }

            return (
                product.name.toLowerCase().includes(term) ||
                product.sku.toLowerCase().includes(term) ||
                (product.barcode ?? '').toLowerCase().includes(term)
            );
        });
    }, [products, search]);

    const unpair = () => {
        if (window.confirm('¿Desemparejar esta terminal en este navegador? Tendrás que capturar un código nuevo.')) {
            onUnpair();
        }
    };

    const formatQuantity = (quantity: string | undefined): string => {
        if (quantity === undefined) {
            return '0';
        }

        return Number(quantity).toLocaleString('es', { maximumFractionDigits: 3 });
    };

    return (
        <div className="min-h-screen bg-neutral-950 text-neutral-100">
            <header className="border-b border-neutral-800 bg-neutral-900/80 px-4 py-3 backdrop-blur sm:px-6">
                <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3">
                    <div>
                        <p className="text-[10px] font-semibold tracking-[0.2em] text-emerald-400 uppercase">Punto de venta</p>
                        <h1 className="text-lg font-semibold tracking-tight">
                            {tenantName} · {device.name}
                        </h1>
                        <p className="text-xs text-neutral-400">
                            {device.branch.name ?? 'Sucursal'} · {device.warehouse.name ?? 'Almacén'}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 text-xs">
                        <span
                            className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 font-medium ${
                                online ? 'bg-emerald-500/15 text-emerald-300' : 'bg-amber-500/15 text-amber-300'
                            }`}
                        >
                            <span className={`size-1.5 rounded-full ${online ? 'bg-emerald-400' : 'bg-amber-400'}`} />
                            {online ? 'En línea' : 'Sin conexión'}
                        </span>

                        <button
                            type="button"
                            onClick={onSync}
                            disabled={!online || syncStatus.status === 'syncing'}
                            className="inline-flex h-9 items-center gap-2 rounded-lg border border-neutral-700 px-3 font-medium text-neutral-200 transition-colors hover:border-neutral-500 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <RefreshCw className={`size-3.5 ${syncStatus.status === 'syncing' ? 'animate-spin' : ''}`} />
                            {syncStatus.status === 'syncing' ? 'Sincronizando…' : 'Sincronizar'}
                        </button>

                        <button
                            type="button"
                            onClick={unpair}
                            className="inline-flex h-9 items-center gap-2 rounded-lg border border-neutral-800 px-3 font-medium text-neutral-400 transition-colors hover:border-red-500/50 hover:text-red-300"
                        >
                            <Unplug className="size-3.5" />
                            Desemparejar
                        </button>
                    </div>
                </div>

                <div className="mx-auto mt-2 flex max-w-7xl flex-wrap items-center gap-x-4 gap-y-1 text-xs text-neutral-500">
                    <span>Última sincronización: {formatDateTime(syncStatus.lastSyncAt)}</span>
                    {syncStatus.status === 'error' && syncStatus.message && <span className="text-red-400">{syncStatus.message}</span>}
                    {syncStatus.status === 'idle' && syncStatus.message && <span className="text-emerald-400">{syncStatus.message}</span>}
                </div>
            </header>

            <main className="mx-auto max-w-7xl px-4 py-6 sm:px-6">
                <div className="flex flex-wrap items-center gap-3">
                    <div className="relative min-w-0 flex-1">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-neutral-500" />
                        <input
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Buscar por nombre, SKU o código de barras"
                            className="h-12 w-full rounded-xl border border-neutral-800 bg-neutral-900 pr-4 pl-10 text-base text-neutral-100 placeholder:text-neutral-500 focus:border-emerald-500 focus:outline-none"
                        />
                    </div>
                    <p className="text-xs text-neutral-500">
                        {filtered.length} de {products.length} productos
                    </p>
                </div>

                {loading ? (
                    <p className="mt-10 text-center text-sm text-neutral-500">Cargando catálogo local…</p>
                ) : filtered.length === 0 ? (
                    <div className="mt-10 rounded-2xl border border-dashed border-neutral-800 p-10 text-center text-sm text-neutral-400">
                        {products.length === 0
                            ? 'El catálogo local está vacío. Conéctate y pulsa Sincronizar para descargarlo.'
                            : 'No hay productos que coincidan con la búsqueda.'}
                    </div>
                ) : (
                    <div className="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        {filtered.map((product) => {
                            const quantity = stockByProduct[product.uuid];

                            return (
                                <article
                                    key={product.uuid}
                                    className="flex flex-col justify-between rounded-xl border border-neutral-800 bg-neutral-900 p-4"
                                >
                                    <div>
                                        <h2 className="line-clamp-2 font-medium text-neutral-100">{product.name}</h2>
                                        <p className="mt-1 font-mono text-xs text-neutral-500">
                                            {product.sku}
                                            {product.barcode ? ` · ${product.barcode}` : ''}
                                        </p>
                                    </div>
                                    <div className="mt-4 flex items-end justify-between gap-2">
                                        <p className="text-lg font-semibold text-emerald-300">{money.format(Number(product.price))}</p>
                                        <span
                                            className={`rounded-full px-2 py-0.5 text-xs font-medium ${
                                                !product.track_stock
                                                    ? 'bg-neutral-800 text-neutral-400'
                                                    : Number(quantity ?? 0) > 0
                                                      ? 'bg-emerald-500/15 text-emerald-300'
                                                      : 'bg-amber-500/15 text-amber-300'
                                            }`}
                                        >
                                            {product.track_stock ? `Stock ${formatQuantity(quantity)}` : 'Sin stock'}
                                        </span>
                                    </div>
                                </article>
                            );
                        })}
                    </div>
                )}
            </main>
        </div>
    );
}
