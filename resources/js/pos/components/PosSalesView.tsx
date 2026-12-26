import { paymentMethodLabel } from '@/lib/sales';
import { AlertTriangle, Eye, Printer, RotateCcw, Search, X } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { describeReviewReason, formatDateTime, formatMoney, formatQuantity } from '../pricing';
import { dateKeyInTimeZone, daysAgoKey, getLocalSaleEntries, todayKey, type LocalSaleEntry } from '../reporting';
import type { PosDeviceInfo, PosReceipt } from '../types';

interface PosSalesViewProps {
    currency: string;
    device: PosDeviceInfo;
    refreshKey: number;
    cashierUnlocked: boolean;
    hasActiveCashier: boolean;
    onReprint: (receipt: PosReceipt) => void;
    onReturn: (receipt: PosReceipt) => void;
}

function receiptStatusLabel(status: PosReceipt['status']): string {
    switch (status) {
        case 'accepted':
            return 'Aceptada';
        case 'needs_review':
            return 'Por revisar';
        case 'queued':
            return 'En cola';
        case 'rejected':
            return 'Rechazada';
    }
}

function receiptStatusClass(status: PosReceipt['status']): string {
    switch (status) {
        case 'accepted':
            return 'bg-emerald-500/15 text-emerald-300';
        case 'needs_review':
            return 'bg-amber-500/15 text-amber-300';
        case 'queued':
            return 'bg-sky-500/15 text-sky-300';
        case 'rejected':
            return 'bg-red-500/15 text-red-300';
    }
}

export default function PosSalesView({ currency, device, refreshKey, cashierUnlocked, hasActiveCashier, onReprint, onReturn }: PosSalesViewProps) {
    const timeZone = device.tenant.timezone;
    const [entries, setEntries] = useState<LocalSaleEntry[]>([]);
    const [loading, setLoading] = useState(true);
    const [search, setSearch] = useState('');
    const [from, setFrom] = useState(() => daysAgoKey(29, timeZone));
    const [to, setTo] = useState(() => todayKey(timeZone));
    const [status, setStatus] = useState('');
    const [method, setMethod] = useState('');
    const [cashier, setCashier] = useState('');
    const [detailUuid, setDetailUuid] = useState<string | null>(null);

    useEffect(() => {
        let cancelled = false;

        (async () => {
            setLoading(true);

            try {
                const list = await getLocalSaleEntries();

                if (!cancelled) {
                    setEntries(list);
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
    }, [refreshKey]);

    const cashiers = useMemo(() => {
        const names = new Set<string>();

        for (const entry of entries) {
            names.add(entry.receipt.cashier_name ?? 'Sin cajero');
        }

        return Array.from(names).sort((left, right) => left.localeCompare(right, 'es'));
    }, [entries]);

    const filtered = useMemo(() => {
        const term = search.trim().toLowerCase();

        return entries.filter((entry) => {
            const receipt = entry.receipt;
            const day = dateKeyInTimeZone(receipt.sold_at, timeZone);

            if (from !== '' && day < from) {
                return false;
            }

            if (to !== '' && day > to) {
                return false;
            }

            if (term !== '' && !entry.folio.toLowerCase().includes(term)) {
                return false;
            }

            if (status !== '' && receipt.status !== status) {
                return false;
            }

            if (method !== '' && !receipt.payments.some((payment) => payment.method.toLowerCase() === method)) {
                return false;
            }

            if (cashier !== '' && (receipt.cashier_name ?? 'Sin cajero') !== cashier) {
                return false;
            }

            return true;
        });
    }, [entries, search, from, to, status, method, cashier, timeZone]);

    const filteredTotal = useMemo(() => filtered.reduce((sum, entry) => sum + (Number(entry.receipt.total) || 0), 0), [filtered]);
    const selected = detailUuid !== null ? (entries.find((entry) => entry.uuid === detailUuid) ?? null) : null;
    const money = (value: string | number) => formatMoney(Number(value), currency);

    const canReturnReceipt = (entry: LocalSaleEntry): boolean =>
        entry.source === 'receipt' &&
        (entry.receipt.status === 'accepted' || entry.receipt.status === 'needs_review') &&
        cashierUnlocked &&
        hasActiveCashier;

    return (
        <div data-testid="pos-sales-view" className="h-full overflow-y-auto bg-neutral-950 p-4 sm:p-5">
            <div className="mx-auto flex max-w-7xl flex-col gap-4">
                <div>
                    <p className="text-[11px] font-semibold tracking-[0.2em] text-emerald-400 uppercase">Historial local</p>
                    <h1 className="text-2xl font-bold tracking-tight">Ventas</h1>
                    <p className="text-sm text-neutral-400">
                        Últimos 30 días en esta terminal · {filtered.length} {filtered.length === 1 ? 'venta' : 'ventas'} por {money(filteredTotal)}
                    </p>
                </div>

                <div className="grid gap-2 rounded-2xl border border-neutral-800 bg-neutral-900 p-3 sm:grid-cols-2 lg:grid-cols-6">
                    <label className="relative sm:col-span-2">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-neutral-500" />
                        <input
                            type="search"
                            data-testid="pos-sales-search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Buscar por folio"
                            className="h-10 w-full rounded-xl border border-neutral-800 bg-neutral-950 pr-3 pl-9 text-sm text-neutral-100 placeholder:text-neutral-500 focus:border-emerald-500 focus:outline-none"
                        />
                    </label>
                    <label className="grid gap-1 text-[11px] text-neutral-400">
                        Desde
                        <input
                            type="date"
                            data-testid="pos-sales-from"
                            value={from}
                            onChange={(event) => setFrom(event.target.value)}
                            className="h-10 rounded-xl border border-neutral-800 bg-neutral-950 px-2 text-sm text-neutral-100 focus:border-emerald-500 focus:outline-none"
                        />
                    </label>
                    <label className="grid gap-1 text-[11px] text-neutral-400">
                        Hasta
                        <input
                            type="date"
                            data-testid="pos-sales-to"
                            value={to}
                            onChange={(event) => setTo(event.target.value)}
                            className="h-10 rounded-xl border border-neutral-800 bg-neutral-950 px-2 text-sm text-neutral-100 focus:border-emerald-500 focus:outline-none"
                        />
                    </label>
                    <label className="grid gap-1 text-[11px] text-neutral-400">
                        Estado
                        <select
                            data-testid="pos-sales-status"
                            value={status}
                            onChange={(event) => setStatus(event.target.value)}
                            className="h-10 rounded-xl border border-neutral-800 bg-neutral-950 px-2 text-sm text-neutral-100 focus:border-emerald-500 focus:outline-none"
                        >
                            <option value="">Todos</option>
                            <option value="accepted">Aceptada</option>
                            <option value="needs_review">Por revisar</option>
                            <option value="queued">En cola</option>
                            <option value="rejected">Rechazada</option>
                        </select>
                    </label>
                    <label className="grid gap-1 text-[11px] text-neutral-400">
                        Método de pago
                        <select
                            data-testid="pos-sales-method"
                            value={method}
                            onChange={(event) => setMethod(event.target.value)}
                            className="h-10 rounded-xl border border-neutral-800 bg-neutral-950 px-2 text-sm text-neutral-100 focus:border-emerald-500 focus:outline-none"
                        >
                            <option value="">Todos</option>
                            <option value="cash">Efectivo</option>
                            <option value="card">Tarjeta</option>
                            <option value="transfer">Transferencia</option>
                        </select>
                    </label>
                    <label className="grid gap-1 text-[11px] text-neutral-400">
                        Cajero
                        <select
                            data-testid="pos-sales-cashier"
                            value={cashier}
                            onChange={(event) => setCashier(event.target.value)}
                            className="h-10 rounded-xl border border-neutral-800 bg-neutral-950 px-2 text-sm text-neutral-100 focus:border-emerald-500 focus:outline-none"
                        >
                            <option value="">Todos</option>
                            {cashiers.map((name) => (
                                <option key={name} value={name}>
                                    {name}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>

                {loading ? (
                    <p className="rounded-2xl border border-neutral-800 bg-neutral-900 p-8 text-center text-sm text-neutral-400">
                        Cargando ventas locales…
                    </p>
                ) : filtered.length === 0 ? (
                    <p className="rounded-2xl border border-dashed border-neutral-800 p-10 text-center text-sm text-neutral-400">
                        {entries.length === 0
                            ? 'Aún no hay ventas registradas en esta terminal.'
                            : 'No hay ventas locales con los filtros seleccionados.'}
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-2xl border border-neutral-800 bg-neutral-900">
                        <table className="w-full min-w-[820px] text-sm">
                            <thead>
                                <tr className="border-b border-neutral-800 text-left text-xs text-neutral-400">
                                    <th className="px-3 py-2.5 font-medium">Folio</th>
                                    <th className="px-3 py-2.5 font-medium">Fecha y hora</th>
                                    <th className="px-3 py-2.5 font-medium">Cajero</th>
                                    <th className="px-3 py-2.5 font-medium">Métodos</th>
                                    <th className="px-3 py-2.5 text-right font-medium">Total</th>
                                    <th className="px-3 py-2.5 font-medium">Estado</th>
                                    <th className="px-3 py-2.5 text-right font-medium">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                {filtered.map((entry) => {
                                    const receipt = entry.receipt;
                                    const adjustment = Number(receipt.adjustment_amount ?? 0);

                                    return (
                                        <tr
                                            key={entry.uuid}
                                            data-testid={`pos-sale-row-${entry.folio}`}
                                            className="border-b border-neutral-800/70 last:border-0"
                                        >
                                            <td className="px-3 py-3 align-top">
                                                <p className="font-mono font-semibold">{entry.folio}</p>
                                                {adjustment !== 0 && <p className="text-[11px] text-sky-300">Ajuste {money(adjustment)}</p>}
                                            </td>
                                            <td className="px-3 py-3 align-top text-neutral-300">{formatDateTime(receipt.sold_at)}</td>
                                            <td className="px-3 py-3 align-top text-neutral-300">{receipt.cashier_name ?? 'Sin cajero'}</td>
                                            <td className="px-3 py-3 align-top text-xs text-neutral-400">
                                                {Array.from(new Set(receipt.payments.map((payment) => paymentMethodLabel(payment.method)))).join(
                                                    ', ',
                                                ) || 'Sin pagos'}
                                            </td>
                                            <td className="px-3 py-3 text-right align-top font-semibold">{money(receipt.total)}</td>
                                            <td className="px-3 py-3 align-top">
                                                <span
                                                    className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${receiptStatusClass(receipt.status)}`}
                                                >
                                                    {receiptStatusLabel(receipt.status)}
                                                </span>
                                                {receipt.status === 'rejected' && (receipt.rejection_errors ?? []).length > 0 && (
                                                    <p
                                                        className="mt-1 max-w-48 truncate text-[11px] text-red-300"
                                                        title={(receipt.rejection_errors ?? []).join(' ')}
                                                    >
                                                        {(receipt.rejection_errors ?? [])[0]}
                                                    </p>
                                                )}
                                                {receipt.status === 'needs_review' && receipt.review_reasons.length > 0 && (
                                                    <p
                                                        className="mt-1 max-w-48 truncate text-[11px] text-amber-300"
                                                        title={receipt.review_reasons.map((reason) => describeReviewReason(reason)).join(' ')}
                                                    >
                                                        {describeReviewReason(receipt.review_reasons[0])}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-3 py-3 text-right align-top">
                                                <button
                                                    type="button"
                                                    data-testid={`pos-sale-detail-${entry.folio}`}
                                                    onClick={() => setDetailUuid(entry.uuid)}
                                                    className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-neutral-700 px-2.5 text-xs font-medium text-neutral-200 hover:border-neutral-500"
                                                >
                                                    <Eye className="size-3.5" />
                                                    Detalle
                                                </button>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}

                <p className="text-xs text-neutral-500">
                    Las ventas en cola o rechazadas se reintentan o descartan desde la Cola de sincronización del riel.
                </p>
            </div>

            {selected && (
                <div className="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-black/75 p-4 backdrop-blur-sm sm:items-center">
                    <div
                        data-testid="pos-sale-detail"
                        className="w-full max-w-2xl rounded-2xl border border-neutral-800 bg-neutral-900 shadow-2xl"
                        role="dialog"
                        aria-modal="true"
                        aria-label={`Detalle de venta ${selected.folio}`}
                    >
                        <div className="flex items-start justify-between gap-3 border-b border-neutral-800 px-5 py-4">
                            <div>
                                <p className="text-xs tracking-wide text-neutral-400 uppercase">Venta</p>
                                <h2 className="font-mono text-xl font-semibold">{selected.folio}</h2>
                                <p className="mt-1 text-xs text-neutral-400">
                                    {formatDateTime(selected.receipt.sold_at)} · {selected.receipt.cashier_name ?? 'Sin cajero'} ·{' '}
                                    {selected.receipt.device_name ?? device.name}
                                </p>
                            </div>
                            <div className="flex items-center gap-2">
                                <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${receiptStatusClass(selected.receipt.status)}`}>
                                    {receiptStatusLabel(selected.receipt.status)}
                                </span>
                                <button
                                    type="button"
                                    data-testid="pos-sale-detail-close"
                                    onClick={() => setDetailUuid(null)}
                                    className="rounded-lg p-2 text-neutral-400 hover:bg-neutral-800 hover:text-neutral-100"
                                    aria-label="Cerrar detalle"
                                >
                                    <X className="size-5" />
                                </button>
                            </div>
                        </div>

                        <div className="max-h-[70vh] space-y-4 overflow-y-auto p-5">
                            {selected.receipt.status === 'rejected' && (selected.receipt.rejection_errors ?? []).length > 0 && (
                                <div className="rounded-xl border border-red-500/40 bg-red-500/10 p-3 text-sm text-red-300">
                                    <p className="flex items-center gap-2 font-medium">
                                        <AlertTriangle className="size-4" />
                                        La venta fue rechazada y no se guardó en el servidor
                                    </p>
                                    <ul className="mt-1 list-inside list-disc text-xs">
                                        {(selected.receipt.rejection_errors ?? []).map((error, index) => (
                                            <li key={index}>{error}</li>
                                        ))}
                                    </ul>
                                </div>
                            )}

                            {selected.receipt.status === 'needs_review' && selected.receipt.review_reasons.length > 0 && (
                                <div className="rounded-xl border border-amber-500/40 bg-amber-500/10 p-3 text-sm text-amber-300">
                                    <p className="font-medium">Requiere revisión en el backoffice</p>
                                    <ul className="mt-1 list-inside list-disc text-xs">
                                        {selected.receipt.review_reasons.map((reason, index) => (
                                            <li key={index}>{describeReviewReason(reason)}</li>
                                        ))}
                                    </ul>
                                </div>
                            )}

                            <div className="overflow-x-auto rounded-xl border border-neutral-800">
                                <table className="w-full min-w-[480px] text-sm">
                                    <thead>
                                        <tr className="border-b border-neutral-800 text-left text-xs text-neutral-400">
                                            <th className="px-3 py-2 font-medium">Producto</th>
                                            <th className="px-3 py-2 text-right font-medium">Cantidad</th>
                                            <th className="px-3 py-2 text-right font-medium">Precio</th>
                                            <th className="px-3 py-2 text-right font-medium">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {selected.receipt.items.map((item, index) => (
                                            <tr key={index} className="border-b border-neutral-800/70 last:border-0">
                                                <td className="px-3 py-2">
                                                    <p className="font-medium">{item.product_name}</p>
                                                    <p className="font-mono text-[11px] text-neutral-500">{item.sku}</p>
                                                    {Number(item.discount_amount ?? 0) > 0 && (
                                                        <p className="text-[11px] text-amber-300">
                                                            Descuento -{money(item.discount_amount ?? 0)}
                                                            {item.discount_reason ? ` · ${item.discount_reason}` : ''}
                                                        </p>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2 text-right">{formatQuantity(Number(item.quantity))}</td>
                                                <td className="px-3 py-2 text-right">{money(item.unit_price)}</td>
                                                <td className="px-3 py-2 text-right font-medium">{money(item.line_total)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1 rounded-xl border border-neutral-800 bg-neutral-950/60 p-3 text-sm">
                                    <div className="flex justify-between text-neutral-400">
                                        <span>Subtotal</span>
                                        <span>{money(selected.receipt.subtotal)}</span>
                                    </div>
                                    {Number(selected.receipt.discount_total ?? 0) > 0 && (
                                        <div className="flex justify-between text-amber-300">
                                            <span>Descuento</span>
                                            <span>-{money(selected.receipt.discount_total ?? 0)}</span>
                                        </div>
                                    )}
                                    <div className="flex justify-between text-neutral-400">
                                        <span>Impuestos</span>
                                        <span>{money(selected.receipt.tax_total)}</span>
                                    </div>
                                    {Number(selected.receipt.adjustment_amount ?? 0) !== 0 && (
                                        <div className="flex justify-between text-sky-300" data-testid="pos-sale-detail-adjustment">
                                            <span>
                                                Ajuste a la cuenta
                                                {selected.receipt.adjustment_reason && (
                                                    <span className="block text-[11px] text-neutral-400">
                                                        Motivo: {selected.receipt.adjustment_reason}
                                                    </span>
                                                )}
                                            </span>
                                            <span>{money(selected.receipt.adjustment_amount ?? 0)}</span>
                                        </div>
                                    )}
                                    <div className="flex justify-between border-t border-neutral-800 pt-1.5 font-semibold">
                                        <span>Total</span>
                                        <span>{money(selected.receipt.total)}</span>
                                    </div>
                                    {Number(selected.receipt.tip_amount ?? 0) > 0 && (
                                        <>
                                            <div className="flex justify-between text-neutral-400">
                                                <span>Propina</span>
                                                <span>{money(selected.receipt.tip_amount ?? 0)}</span>
                                            </div>
                                            <div className="flex justify-between border-t border-neutral-800 pt-1.5 font-semibold">
                                                <span>Total cobrado</span>
                                                <span>{money(Number(selected.receipt.total) + Number(selected.receipt.tip_amount ?? 0))}</span>
                                            </div>
                                        </>
                                    )}
                                </div>

                                <div className="space-y-1 rounded-xl border border-neutral-800 bg-neutral-950/60 p-3 text-sm">
                                    <p className="mb-1 text-xs font-medium text-neutral-400">Pagos</p>
                                    {selected.receipt.payments.length === 0 ? (
                                        <p className="text-neutral-500">Sin pagos registrados.</p>
                                    ) : (
                                        selected.receipt.payments.map((payment, index) => (
                                            <div key={index} className="flex justify-between text-neutral-300">
                                                <span>
                                                    {paymentMethodLabel(payment.method)}
                                                    {payment.reference ? ` (${payment.reference})` : ''}
                                                </span>
                                                <span className="font-medium">{money(payment.amount)}</span>
                                            </div>
                                        ))
                                    )}
                                    {selected.receipt.cash_received && (
                                        <div className="flex justify-between text-neutral-400">
                                            <span>Efectivo recibido</span>
                                            <span>{money(selected.receipt.cash_received)}</span>
                                        </div>
                                    )}
                                    {selected.receipt.change && (
                                        <div className="flex justify-between text-neutral-400">
                                            <span>Cambio</span>
                                            <span>{money(selected.receipt.change)}</span>
                                        </div>
                                    )}
                                </div>
                            </div>

                            <dl className="grid gap-1 text-xs text-neutral-400 sm:grid-cols-2">
                                <div>
                                    <dt className="inline">Terminal: </dt>
                                    <dd className="inline text-neutral-200">{selected.receipt.device_name ?? '—'}</dd>
                                </div>
                                <div>
                                    <dt className="inline">Sucursal: </dt>
                                    <dd className="inline text-neutral-200">{selected.receipt.branch_name ?? '—'}</dd>
                                </div>
                                <div>
                                    <dt className="inline">Almacén: </dt>
                                    <dd className="inline text-neutral-200">{selected.receipt.warehouse_name ?? '—'}</dd>
                                </div>
                                <div>
                                    <dt className="inline">UUID: </dt>
                                    <dd className="inline font-mono break-all text-neutral-300">{selected.receipt.uuid}</dd>
                                </div>
                            </dl>
                        </div>

                        <div className="flex flex-wrap items-center justify-end gap-2 border-t border-neutral-800 px-5 py-4">
                            {canReturnReceipt(selected) ? (
                                <button
                                    type="button"
                                    data-testid="pos-sale-return"
                                    onClick={() => {
                                        const receipt = selected.receipt;
                                        setDetailUuid(null);
                                        onReturn(receipt);
                                    }}
                                    className="inline-flex h-10 items-center gap-2 rounded-xl border border-neutral-700 px-4 text-sm font-medium text-neutral-200 hover:border-neutral-500"
                                >
                                    <RotateCcw className="size-4" />
                                    Devolver
                                </button>
                            ) : (
                                selected.source === 'queued' && (
                                    <span className="mr-auto text-xs text-neutral-500">
                                        La devolución estará disponible cuando la venta se sincronice.
                                    </span>
                                )
                            )}
                            <button
                                type="button"
                                data-testid="pos-sale-reprint"
                                onClick={() => onReprint(selected.receipt)}
                                className="inline-flex h-10 items-center gap-2 rounded-xl border border-neutral-700 px-4 text-sm font-medium text-neutral-200 hover:border-neutral-500"
                            >
                                <Printer className="size-4" />
                                Reimprimir
                            </button>
                            <button
                                type="button"
                                onClick={() => setDetailUuid(null)}
                                className="h-10 rounded-xl bg-emerald-500 px-4 text-sm font-semibold text-neutral-950 hover:bg-emerald-400"
                            >
                                Cerrar
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
