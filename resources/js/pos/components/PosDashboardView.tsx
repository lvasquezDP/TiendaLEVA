import { AlertTriangle, ArrowRight, Banknote, ListChecks, ReceiptText, ShoppingCart, TrendingUp, Wallet } from 'lucide-react';
import { useEffect, useState } from 'react';
import { calculateExpectedCash } from '../cash';
import { formatMoney, formatQuantity } from '../pricing';
import { getDashboardData, type DashboardData } from '../reporting';
import type { PosCashier, PosCashSessionLocal, PosDeviceInfo, PosSyncStatus } from '../types';

interface PosDashboardViewProps {
    currency: string;
    device: PosDeviceInfo;
    refreshKey: number;
    cashSession: PosCashSessionLocal | null;
    cashLoaded: boolean;
    activeCashier: PosCashier | null;
    cashierUnlocked: boolean;
    online: boolean;
    syncStatus: PosSyncStatus;
    queuedCount: number;
    onNavigate: (view: 'sell' | 'products' | 'sales') => void;
}

function formatHour(iso: string | null | undefined, timeZone: string | null): string {
    if (!iso) {
        return '—';
    }

    try {
        return new Intl.DateTimeFormat('es-MX', {
            hour: 'numeric',
            minute: '2-digit',
            timeZone: timeZone ?? undefined,
        }).format(new Date(iso));
    } catch {
        return new Intl.DateTimeFormat('es-MX', { hour: 'numeric', minute: '2-digit' }).format(new Date(iso));
    }
}

function receiptStatusLabel(status: string): string {
    switch (status) {
        case 'accepted':
            return 'Aceptada';
        case 'needs_review':
            return 'Por revisar';
        case 'queued':
            return 'En cola';
        case 'rejected':
            return 'Rechazada';
        default:
            return status;
    }
}

function receiptStatusClass(status: string): string {
    switch (status) {
        case 'accepted':
            return 'bg-emerald-500/15 text-emerald-300';
        case 'needs_review':
            return 'bg-amber-500/15 text-amber-300';
        case 'queued':
            return 'bg-sky-500/15 text-sky-300';
        case 'rejected':
            return 'bg-red-500/15 text-red-300';
        default:
            return 'bg-neutral-800 text-neutral-300';
    }
}

export default function PosDashboardView({
    currency,
    device,
    refreshKey,
    cashSession,
    cashLoaded,
    activeCashier,
    cashierUnlocked,
    online,
    syncStatus,
    queuedCount,
    onNavigate,
}: PosDashboardViewProps) {
    const [data, setData] = useState<DashboardData | null>(null);
    const [expectedCash, setExpectedCash] = useState<number | null>(null);
    const [loading, setLoading] = useState(true);
    const timeZone = device.tenant.timezone;

    useEffect(() => {
        let cancelled = false;

        (async () => {
            setLoading(true);

            try {
                const snapshot = await getDashboardData({
                    warehouseUuid: device.warehouse.uuid,
                    timeZone,
                });
                let expected: number | null = null;

                if (cashSession?.status === 'open') {
                    expected = await calculateExpectedCash(cashSession);
                } else if (cashSession?.status === 'closed' && cashSession.expected_amount) {
                    expected = Number(cashSession.expected_amount);
                }

                if (!cancelled) {
                    setData(snapshot);
                    setExpectedCash(expected);
                }
            } finally {
                if (!cancelled) {
                    setLoading(false);
                }
            }
        })();

        return () => {
            cancelled = true;
        };
    }, [refreshKey, device.warehouse.uuid, timeZone, cashSession]);

    const money = (value: number | string) => formatMoney(Number(value), currency);
    const sessionLabel = !cashLoaded
        ? 'Cargando…'
        : cashSession?.status === 'open'
          ? 'Caja abierta'
          : cashSession?.status === 'closed'
            ? 'Caja cerrada'
            : 'Sin sesión de caja';

    return (
        <div data-testid="pos-dashboard" className="h-full overflow-y-auto bg-neutral-950 p-4 sm:p-5">
            <div className="mx-auto flex max-w-7xl flex-col gap-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <p className="text-[11px] font-semibold tracking-[0.2em] text-emerald-400 uppercase">Terminal POS</p>
                        <h1 className="text-2xl font-bold tracking-tight">Panel</h1>
                        <p className="text-sm text-neutral-400">
                            Resumen local de hoy ({data?.dateKey ?? '…'}) · {device.branch.name ?? 'Sucursal'} · {device.warehouse.name ?? 'Almacén'}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            onClick={() => onNavigate('sell')}
                            className="inline-flex h-10 items-center gap-2 rounded-xl bg-emerald-500 px-4 text-sm font-semibold text-neutral-950 hover:bg-emerald-400"
                        >
                            <ShoppingCart className="size-4" />
                            Nueva venta
                        </button>
                        <button
                            type="button"
                            onClick={() => onNavigate('sales')}
                            className="inline-flex h-10 items-center gap-2 rounded-xl border border-neutral-700 px-4 text-sm font-medium text-neutral-200 hover:border-neutral-500"
                        >
                            <ReceiptText className="size-4" />
                            Ver ventas
                        </button>
                    </div>
                </div>

                {loading && data === null ? (
                    <p className="rounded-2xl border border-neutral-800 bg-neutral-900 p-8 text-center text-sm text-neutral-400">
                        Cargando métricas locales…
                    </p>
                ) : (
                    data !== null && (
                        <>
                            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                <section className="rounded-2xl border border-neutral-800 bg-neutral-900 p-4" data-testid="pos-dashboard-sales-card">
                                    <p className="text-xs text-neutral-400">Ventas de hoy</p>
                                    <p data-testid="pos-dashboard-sales-total" className="mt-1 text-3xl font-bold text-emerald-300">
                                        {money(data.salesTotal)}
                                    </p>
                                    <p className="mt-1 text-xs text-neutral-500">Incluye ajustes a la cuenta · propinas {money(data.tipsTotal)}</p>
                                </section>
                                <section
                                    className="rounded-2xl border border-neutral-800 bg-neutral-900 p-4"
                                    data-testid="pos-dashboard-tickets-card"
                                >
                                    <p className="text-xs text-neutral-400">Tickets</p>
                                    <p data-testid="pos-dashboard-tickets" className="mt-1 text-3xl font-bold">
                                        {data.salesCount}
                                    </p>
                                    <p className="mt-1 text-xs text-neutral-500">Ventas locales registradas hoy</p>
                                </section>
                                <section
                                    className="rounded-2xl border border-neutral-800 bg-neutral-900 p-4"
                                    data-testid="pos-dashboard-average-card"
                                >
                                    <p className="text-xs text-neutral-400">Ticket promedio</p>
                                    <p data-testid="pos-dashboard-average" className="mt-1 text-3xl font-bold">
                                        {money(data.averageTicket)}
                                    </p>
                                    <p className="mt-1 text-xs text-neutral-500">Ventas de hoy ÷ tickets</p>
                                </section>
                                <section className="rounded-2xl border border-neutral-800 bg-neutral-900 p-4" data-testid="pos-dashboard-cash-card">
                                    <p className="flex items-center gap-1.5 text-xs text-neutral-400">
                                        <Wallet className="size-3.5" />
                                        Efectivo esperado en caja
                                    </p>
                                    <p data-testid="pos-dashboard-cash-expected" className="mt-1 text-3xl font-bold text-sky-300">
                                        {expectedCash !== null ? money(expectedCash) : '—'}
                                    </p>
                                    <p className="mt-1 text-xs text-neutral-500">
                                        {sessionLabel}
                                        {cashSession?.status === 'open' && cashSession.opening_amount
                                            ? ` · fondo ${money(cashSession.opening_amount)}`
                                            : ''}
                                    </p>
                                </section>
                            </div>

                            <div className="grid gap-4 lg:grid-cols-[1.15fr_0.85fr]">
                                <section className="rounded-2xl border border-neutral-800 bg-neutral-900 p-4">
                                    <h2 className="flex items-center gap-2 text-sm font-semibold">
                                        <Banknote className="size-4 text-emerald-300" />
                                        Métodos de pago de hoy
                                    </h2>
                                    {data.paymentMethods.length === 0 ? (
                                        <p
                                            data-testid="pos-dashboard-methods-empty"
                                            className="mt-3 rounded-xl border border-dashed border-neutral-800 p-4 text-sm text-neutral-500"
                                        >
                                            Sin cobros registrados hoy.
                                        </p>
                                    ) : (
                                        <ul className="mt-3 space-y-2">
                                            {data.paymentMethods.map((method) => (
                                                <li
                                                    key={method.method}
                                                    className="flex items-center justify-between rounded-xl border border-neutral-800 bg-neutral-950/60 px-3 py-2 text-sm"
                                                >
                                                    <span className="text-neutral-300">{method.label}</span>
                                                    <span className="font-semibold">{money(method.amount)}</span>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </section>

                                <section className="rounded-2xl border border-neutral-800 bg-neutral-900 p-4" data-testid="pos-dashboard-status">
                                    <h2 className="flex items-center gap-2 text-sm font-semibold">
                                        <ListChecks className="size-4 text-sky-300" />
                                        Estado de la terminal
                                    </h2>
                                    <dl className="mt-3 grid gap-2 text-sm">
                                        <div className="flex items-center justify-between gap-3">
                                            <dt className="text-neutral-400">Caja</dt>
                                            <dd className="text-right font-medium">{sessionLabel}</dd>
                                        </div>
                                        <div className="flex items-center justify-between gap-3">
                                            <dt className="text-neutral-400">Cajero</dt>
                                            <dd className="text-right font-medium">
                                                {activeCashier ? `${activeCashier.name} · ${activeCashier.role_label}` : 'Sin cajero'}
                                                <span className="block text-xs font-normal text-neutral-500">
                                                    {cashierUnlocked ? 'Turno desbloqueado' : 'Turno bloqueado (pide PIN)'}
                                                </span>
                                            </dd>
                                        </div>
                                        <div className="flex items-center justify-between gap-3">
                                            <dt className="text-neutral-400">Conexión</dt>
                                            <dd className={`font-medium ${online ? 'text-emerald-300' : 'text-amber-300'}`}>
                                                {online ? 'En línea' : 'Sin conexión (operando offline)'}
                                            </dd>
                                        </div>
                                        <div className="flex items-center justify-between gap-3">
                                            <dt className="text-neutral-400">Sincronización</dt>
                                            <dd className="text-right font-medium">
                                                {syncStatus.status === 'syncing'
                                                    ? 'Sincronizando…'
                                                    : syncStatus.status === 'error'
                                                      ? 'Con error (reintentando)'
                                                      : 'Al día'}
                                                <span className="block text-xs font-normal text-neutral-500">
                                                    Última: {syncStatus.lastSyncAt ? formatHour(syncStatus.lastSyncAt, timeZone) : 'nunca'}
                                                </span>
                                            </dd>
                                        </div>
                                        <div className="flex items-center justify-between gap-3">
                                            <dt className="text-neutral-400">Cola local</dt>
                                            <dd className="text-right font-medium">
                                                {queuedCount === 0 ? 'Sin pendientes' : `${queuedCount} pendientes`}
                                                <span className="block text-xs font-normal text-neutral-500">
                                                    {data.queue.sales} ventas · {data.queue.cashEvents} caja · {data.queue.cashMovements} movimientos
                                                    · {data.queue.returns} devoluciones
                                                </span>
                                            </dd>
                                        </div>
                                    </dl>
                                </section>
                            </div>

                            <div className="grid gap-4 lg:grid-cols-3">
                                <section
                                    className="rounded-2xl border border-neutral-800 bg-neutral-900 p-4"
                                    data-testid="pos-dashboard-top-products"
                                >
                                    <h2 className="flex items-center gap-2 text-sm font-semibold">
                                        <TrendingUp className="size-4 text-emerald-300" />
                                        Más vendidos del día
                                    </h2>
                                    {data.topProducts.length === 0 ? (
                                        <p className="mt-3 rounded-xl border border-dashed border-neutral-800 p-4 text-sm text-neutral-500">
                                            Aún no hay productos vendidos hoy.
                                        </p>
                                    ) : (
                                        <ol className="mt-3 space-y-2">
                                            {data.topProducts.map((product, index) => (
                                                <li key={product.product_uuid} className="flex items-center justify-between gap-2 text-sm">
                                                    <span className="flex min-w-0 items-center gap-2">
                                                        <span className="rounded-lg bg-neutral-800 px-2 py-0.5 text-xs font-semibold text-emerald-300">
                                                            #{index + 1}
                                                        </span>
                                                        <span className="truncate text-neutral-200">{product.name}</span>
                                                    </span>
                                                    <span className="shrink-0 text-xs text-neutral-400">
                                                        {formatQuantity(product.quantity)} vendidos
                                                    </span>
                                                </li>
                                            ))}
                                        </ol>
                                    )}
                                </section>

                                <section
                                    className="rounded-2xl border border-neutral-800 bg-neutral-900 p-4"
                                    data-testid="pos-dashboard-recent-sales"
                                >
                                    <h2 className="flex items-center gap-2 text-sm font-semibold">
                                        <ReceiptText className="size-4 text-sky-300" />
                                        Últimas ventas
                                    </h2>
                                    {data.recentSales.length === 0 ? (
                                        <p className="mt-3 rounded-xl border border-dashed border-neutral-800 p-4 text-sm text-neutral-500">
                                            Aún no hay ventas hoy en esta terminal.
                                        </p>
                                    ) : (
                                        <ul className="mt-3 space-y-2">
                                            {data.recentSales.map((sale) => (
                                                <li
                                                    key={sale.uuid}
                                                    className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-neutral-800 bg-neutral-950/60 px-3 py-2 text-sm"
                                                >
                                                    <div>
                                                        <p className="font-mono font-semibold">{sale.folio}</p>
                                                        <p className="text-xs text-neutral-500">
                                                            {formatHour(sale.sold_at, timeZone)} · {sale.payment_labels.join(', ') || 'Sin pagos'}
                                                        </p>
                                                    </div>
                                                    <div className="text-right">
                                                        <p className="font-semibold">{money(sale.total)}</p>
                                                        <span
                                                            className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${receiptStatusClass(sale.status)}`}
                                                        >
                                                            {receiptStatusLabel(sale.status)}
                                                        </span>
                                                    </div>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </section>

                                <section className="rounded-2xl border border-neutral-800 bg-neutral-900 p-4" data-testid="pos-dashboard-low-stock">
                                    <h2 className="flex items-center gap-2 text-sm font-semibold">
                                        <AlertTriangle className="size-4 text-amber-300" />
                                        Stock bajo
                                    </h2>
                                    {data.lowStock.length === 0 ? (
                                        <p className="mt-3 rounded-xl border border-dashed border-neutral-800 p-4 text-sm text-neutral-500">
                                            Sin productos con stock bajo en este almacén.
                                        </p>
                                    ) : (
                                        <ul className="mt-3 space-y-2">
                                            {data.lowStock.map((row) => (
                                                <li
                                                    key={row.product_uuid}
                                                    className="flex items-center justify-between gap-2 rounded-xl border border-amber-500/30 bg-amber-500/5 px-3 py-2 text-sm"
                                                >
                                                    <div className="min-w-0">
                                                        <p className="truncate font-medium">{row.name}</p>
                                                        <p className="font-mono text-[11px] text-neutral-500">{row.sku}</p>
                                                    </div>
                                                    <span
                                                        className={`shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold ${
                                                            row.out_of_stock ? 'bg-red-500/15 text-red-300' : 'bg-amber-500/20 text-amber-200'
                                                        }`}
                                                    >
                                                        {row.out_of_stock
                                                            ? 'Agotado'
                                                            : `Stock ${formatQuantity(row.quantity)} · mín ${formatQuantity(row.min_quantity)}`}
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    <button
                                        type="button"
                                        onClick={() => onNavigate('products')}
                                        className="mt-3 inline-flex items-center gap-1 text-xs font-medium text-emerald-300 hover:underline"
                                    >
                                        Ver catálogo local
                                        <ArrowRight className="size-3.5" />
                                    </button>
                                </section>
                            </div>
                        </>
                    )
                )}
            </div>
        </div>
    );
}
