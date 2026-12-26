import { paymentMethodLabel } from '@/lib/sales';
import { RotateCcw, Search, X } from 'lucide-react';
import { FormEventHandler, useEffect, useMemo, useState } from 'react';
import { db } from '../db';
import { calculateLine, formatDateTime, formatMoney, round2, round3 } from '../pricing';
import {
    calculateReturnAdjustmentShare,
    createLocalReturn,
    getReceiptBaseTotal,
    getReturnedQuantities,
    getSaleReturnContext,
    refundTotalWithAdjustment,
    type SelectedReturnLine,
} from '../returns';
import { flushOutbox, isUnauthorized } from '../sales';
import type { PosCashier, PosCreditNoteLocal, PosReceipt } from '../types';

interface ReturnModalProps {
    token: string;
    currency: string;
    cashSessionUuid: string | null;
    cashSessionOpen: boolean;
    cashier: PosCashier;
    initialReceipt?: PosReceipt | null;
    onClose: () => void;
    onOutboxChanged: () => void;
    onUnauthorized: () => void;
}

const SUPPORTED_METHODS = ['cash', 'card', 'transfer'];

function allowedRefundMethods(receipt: PosReceipt, cashier: PosCashier): string[] {
    if (cashier.role === 'owner' || cashier.role === 'admin') {
        return SUPPORTED_METHODS;
    }

    const original = Array.from(new Set(receipt.payments.map((payment) => payment.method.toLowerCase())));

    return original.filter((method) => SUPPORTED_METHODS.includes(method));
}

export default function ReturnModal({
    token,
    currency,
    cashSessionUuid,
    cashSessionOpen,
    cashier,
    initialReceipt = null,
    onClose,
    onOutboxChanged,
    onUnauthorized,
}: ReturnModalProps) {
    const [folio, setFolio] = useState('');
    const [searching, setSearching] = useState(false);
    const [searchError, setSearchError] = useState<string | null>(null);
    const [receipt, setReceipt] = useState<PosReceipt | null>(null);
    const [productUuids, setProductUuids] = useState<Array<string | null>>([]);
    const [returnedQuantities, setReturnedQuantities] = useState<Record<string, number>>({});
    const [returnContext, setReturnContext] = useState({ returnedBase: 0, adjustmentRefunded: 0 });
    const [quantities, setQuantities] = useState<Record<number, string>>({});
    const [refundMethod, setRefundMethod] = useState('cash');
    const [notes, setNotes] = useState('');
    const [formError, setFormError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const [result, setResult] = useState<PosCreditNoteLocal | null>(null);
    const [resultError, setResultError] = useState<string | null>(null);

    const allowedMethods = useMemo(() => (receipt ? allowedRefundMethods(receipt, cashier) : []), [receipt, cashier]);

    const returnableFor = (index: number): number => {
        if (!receipt) {
            return 0;
        }

        const productUuid = productUuids[index];
        const item = receipt.items[index];

        if (!productUuid || !item) {
            return 0;
        }

        return Math.max(0, round3(item.quantity - (returnedQuantities[productUuid] ?? 0)));
    };

    const selectedLines = useMemo<SelectedReturnLine[]>(() => {
        if (!receipt) {
            return [];
        }

        const lines: SelectedReturnLine[] = [];

        receipt.items.forEach((item, index) => {
            const productUuid = productUuids[index];
            const quantity = round3(Number(quantities[index] ?? 0));

            if (!productUuid || quantity <= 0) {
                return;
            }

            const fullDiscount = Number(item.discount_amount ?? 0);
            const originalQuantity = Number(item.quantity);
            const proportionalDiscount =
                fullDiscount > 0 && originalQuantity > 0
                    ? Math.abs(quantity - originalQuantity) < 0.0005
                        ? round2(fullDiscount)
                        : round2(fullDiscount * (quantity / originalQuantity))
                    : 0;

            lines.push({
                product_uuid: productUuid,
                product_name: item.product_name,
                sku: item.sku,
                quantity,
                unit_price: item.unit_price,
                discount_amount: proportionalDiscount,
                tax_rate: item.tax_rate,
                tax_included: item.tax_included,
            });
        });

        return lines;
    }, [receipt, productUuids, quantities]);

    const totals = useMemo(() => {
        let subtotal = 0;
        let taxTotal = 0;
        let baseTotal = 0;

        for (const line of selectedLines) {
            const calculated = calculateLine(
                line.quantity,
                Number(line.unit_price),
                Number(line.tax_rate),
                line.tax_included,
                'amount',
                line.discount_amount ?? 0,
            );
            subtotal = round2(subtotal + calculated.subtotal);
            taxTotal = round2(taxTotal + calculated.tax);
            baseTotal = round2(baseTotal + calculated.total);
        }

        const adjustmentShare = receipt
            ? calculateReturnAdjustmentShare({
                  saleAdjustment: Number(receipt.adjustment_amount ?? 0),
                  saleBaseTotal: getReceiptBaseTotal(receipt),
                  previousReturnedBase: returnContext.returnedBase,
                  previousAdjustmentRefunded: returnContext.adjustmentRefunded,
                  currentReturnedBase: baseTotal,
              })
            : 0;
        const total = refundTotalWithAdjustment(baseTotal, adjustmentShare);

        return { subtotal, tax_total: taxTotal, adjustment_amount: round2(total - baseTotal), total };
    }, [selectedLines, receipt, returnContext]);

    const hydrateReceipt = async (found: PosReceipt) => {
        const resolved = await Promise.all(
            found.items.map(async (item) => {
                if (item.product_uuid) {
                    return item.product_uuid;
                }

                if (!item.sku) {
                    return null;
                }

                const product = await db.products.where('sku').equals(item.sku).first();

                return product?.uuid ?? null;
            }),
        );

        const [returned, context] = await Promise.all([getReturnedQuantities(found.uuid), getSaleReturnContext(found.uuid)]);
        const methods = allowedRefundMethods(found, cashier);

        setReceipt(found);
        setProductUuids(resolved);
        setReturnedQuantities(returned);
        setReturnContext(context);
        setQuantities({});
        setNotes('');
        setRefundMethod(methods[0] ?? 'cash');
        setSearchError(null);
        setFormError(null);
        setResult(null);
        setResultError(null);
    };

    useEffect(() => {
        if (!initialReceipt) {
            return;
        }

        let cancelled = false;

        (async () => {
            try {
                if (!cancelled) {
                    await hydrateReceipt(initialReceipt);
                }
            } catch {
                if (!cancelled) {
                    setSearchError('No se pudo preparar el ticket para devolución.');
                }
            }
        })();

        return () => {
            cancelled = true;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [initialReceipt]);

    const search: FormEventHandler = async (event) => {
        event.preventDefault();

        const term = folio.trim().toUpperCase();

        if (term === '') {
            setSearchError('Escribe el folio del ticket a devolver.');
            return;
        }

        setSearching(true);
        setSearchError(null);
        setResult(null);
        setResultError(null);
        setFormError(null);

        try {
            const receipts = await db.receipts.toArray();
            const found = receipts.find((candidate) => candidate.folio.toUpperCase() === term);

            if (!found) {
                const queued = await db.outbox.toArray();
                const pending = queued.find((entry) => entry.receipt.folio.toUpperCase() === term);

                setSearchError(
                    pending
                        ? 'La venta aún está en cola de envío. Sincronízala antes de registrar una devolución.'
                        : 'No se encontró un ticket sincronizado con ese folio en esta terminal.',
                );
                setReceipt(null);
                return;
            }

            await hydrateReceipt(found);
        } catch {
            setSearchError('No se pudo consultar el ticket local.');
        } finally {
            setSearching(false);
        }
    };

    const submit: FormEventHandler = async (event) => {
        event.preventDefault();

        if (!receipt) {
            return;
        }

        if (!cashSessionOpen || !cashSessionUuid) {
            setFormError('Abre una sesión de caja antes de registrar devoluciones.');
            return;
        }

        if (allowedMethods.length === 0 || !allowedMethods.includes(refundMethod)) {
            setFormError('No hay un método de reembolso permitido para esta venta.');
            return;
        }

        if (selectedLines.length === 0) {
            setFormError('Indica al menos una cantidad a devolver.');
            return;
        }

        for (let index = 0; index < receipt.items.length; index += 1) {
            const quantity = round3(Number(quantities[index] ?? 0));

            if (quantity > returnableFor(index) + 0.0005) {
                setFormError(`La cantidad de ${receipt.items[index].product_name} supera lo disponible para devolver.`);
                return;
            }
        }

        setProcessing(true);
        setFormError(null);

        try {
            const local = await createLocalReturn({
                receipt,
                lines: selectedLines,
                refundMethod,
                notes,
                cashSessionUuid,
                cashier,
            });

            try {
                const outcome = await flushOutbox(token);
                const rejected = outcome.returnsRejected.find((item) => item.uuid === local.uuid);

                if (rejected) {
                    const current = (await db.credit_notes.get(local.uuid)) ?? local;
                    setResult(current);
                    setResultError(rejected.errors.join(' ') || 'La devolución fue rechazada por el servidor.');
                    return;
                }

                const synced = outcome.returnsSynced.find((item) => item.uuid === local.uuid);

                if (synced) {
                    setResult(synced);
                    return;
                }

                const current = (await db.credit_notes.get(local.uuid)) ?? local;
                setResult(current);

                if (current.status === 'rejected') {
                    setResultError(current.error ?? 'La devolución fue rechazada por el servidor.');
                }
            } catch (flushError) {
                if (isUnauthorized(flushError)) {
                    onUnauthorized();
                    return;
                }

                // La devolución ya está en return_outbox; mostrarla pendiente
                // evita que el usuario la capture dos veces.
                setResult(local);
                return;
            }
        } catch (error) {
            if (isUnauthorized(error)) {
                onUnauthorized();
                return;
            }

            setFormError(error instanceof Error ? error.message : 'No se pudo registrar la devolución.');
        } finally {
            setProcessing(false);
            onOutboxChanged();
        }
    };

    const money = (value: string | number) => formatMoney(Number(value), currency);

    return (
        <div className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/75 p-4 backdrop-blur-sm sm:items-center">
            <div
                className="w-full max-w-2xl rounded-2xl border border-neutral-800 bg-neutral-900 shadow-2xl"
                role="dialog"
                aria-modal="true"
                aria-label="Devoluciones"
            >
                <div className="flex items-center justify-between border-b border-neutral-800 px-5 py-4">
                    <div>
                        <p className="flex items-center gap-2 text-xs tracking-wide text-neutral-400 uppercase">
                            <RotateCcw className="size-3.5" />
                            Devoluciones
                        </p>
                        <h2 className="text-lg font-semibold">{result ? 'Resultado de la devolución' : 'Buscar ticket para devolver'}</h2>
                    </div>
                    <button
                        type="button"
                        data-testid="pos-return-close"
                        onClick={onClose}
                        disabled={processing}
                        className="rounded-lg p-2 text-neutral-400 hover:bg-neutral-800 hover:text-neutral-100 disabled:opacity-40"
                        aria-label="Cerrar"
                    >
                        <X className="size-5" />
                    </button>
                </div>

                {result ? (
                    <div className="space-y-4 p-5">
                        <div
                            className={`rounded-xl border p-4 text-sm ${
                                result.status === 'accepted'
                                    ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                                    : result.status === 'rejected'
                                      ? 'border-red-500/40 bg-red-500/10 text-red-300'
                                      : 'border-amber-500/40 bg-amber-500/10 text-amber-300'
                            }`}
                        >
                            <p className="font-semibold">
                                {result.status === 'accepted'
                                    ? `Devolución registrada · ${result.folio}`
                                    : result.status === 'rejected'
                                      ? 'La devolución fue rechazada'
                                      : 'Devolución en cola de envío'}
                            </p>
                            {resultError && <p className="mt-1">{resultError}</p>}
                            {result.status === 'pending' && (
                                <p className="mt-1 text-xs opacity-80">
                                    Se enviará automáticamente al reconectar, con los reintentos en segundo plano o al pulsar Sincronizar.
                                </p>
                            )}
                        </div>

                        <div className="grid gap-2 rounded-xl border border-neutral-800 bg-neutral-950/60 p-4 text-sm">
                            <div className="flex justify-between text-neutral-400">
                                <span>Ticket original</span>
                                <span>{result.sale_folio}</span>
                            </div>
                            <div className="flex justify-between text-neutral-400">
                                <span>Reembolso</span>
                                <span>{paymentMethodLabel(result.refund_method)}</span>
                            </div>
                            <div className="flex justify-between text-neutral-400">
                                <span>Cajero</span>
                                <span>{result.cashier_name ?? cashier.name}</span>
                            </div>
                            <div className="flex justify-between border-t border-neutral-800 pt-2 text-base font-semibold">
                                <span>Total devuelto</span>
                                <span>{money(result.refund_amount)}</span>
                            </div>
                            {result.status === 'accepted' && (
                                <p className="text-xs text-neutral-500">El stock de los artículos devueltos regresó al almacén de la terminal.</p>
                            )}
                        </div>

                        <ul className="space-y-1 rounded-xl border border-neutral-800 p-3 text-sm">
                            {result.items.map((item, index) => (
                                <li key={index} className="flex justify-between gap-3 text-neutral-300">
                                    <span>
                                        {item.product_name} × {Number(item.quantity).toLocaleString('es', { maximumFractionDigits: 3 })}
                                    </span>
                                    <span className="font-medium">{money(item.line_total)}</span>
                                </li>
                            ))}
                        </ul>

                        <button
                            type="button"
                            data-testid="pos-return-done"
                            onClick={onClose}
                            className="h-11 w-full rounded-xl bg-emerald-500 text-sm font-semibold text-neutral-950 hover:bg-emerald-400"
                        >
                            Cerrar
                        </button>
                    </div>
                ) : !receipt ? (
                    <form onSubmit={search} className="space-y-4 p-5">
                        <p className="text-sm text-neutral-400">
                            Captura el folio del ticket sincronizado en esta terminal. Solo se pueden devolver ventas ya sincronizadas.
                        </p>
                        {searchError && (
                            <div className="rounded-lg border border-red-500/40 bg-red-500/10 px-3 py-2 text-sm text-red-300">{searchError}</div>
                        )}
                        <div className="flex flex-wrap items-center gap-2">
                            <input
                                type="text"
                                data-testid="pos-return-folio-input"
                                value={folio}
                                onChange={(event) => setFolio(event.target.value.toUpperCase())}
                                placeholder="POS-1"
                                autoFocus
                                className="h-12 min-w-48 flex-1 rounded-xl border border-neutral-700 bg-neutral-950 px-4 font-mono text-lg text-neutral-100 uppercase focus:border-emerald-500 focus:outline-none"
                            />
                            <button
                                type="submit"
                                data-testid="pos-return-search"
                                disabled={searching}
                                className="inline-flex h-12 items-center gap-2 rounded-xl bg-emerald-500 px-5 text-sm font-semibold text-neutral-950 hover:bg-emerald-400 disabled:opacity-50"
                            >
                                <Search className="size-4" />
                                {searching ? 'Buscando…' : 'Buscar ticket'}
                            </button>
                        </div>
                    </form>
                ) : (
                    <form onSubmit={submit} className="space-y-4 p-5">
                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-neutral-800 bg-neutral-950/60 p-4 text-sm">
                            <div>
                                <p className="font-semibold">{receipt.folio}</p>
                                <p className="text-xs text-neutral-500">
                                    {formatDateTime(receipt.sold_at)} · Total {money(receipt.total)}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => {
                                    setReceipt(null);
                                    setSearchError(null);
                                    setQuantities({});
                                }}
                                disabled={processing}
                                className="text-xs text-neutral-400 hover:text-neutral-200 disabled:opacity-50"
                            >
                                Cambiar ticket
                            </button>
                        </div>

                        {!cashSessionOpen && (
                            <div className="rounded-lg border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-sm text-amber-300">
                                Abre una sesión de caja antes de registrar devoluciones.
                            </div>
                        )}

                        {formError && (
                            <div className="rounded-lg border border-red-500/40 bg-red-500/10 px-3 py-2 text-sm text-red-300">{formError}</div>
                        )}

                        <div className="space-y-2">
                            <p className="text-sm font-medium text-neutral-300">Cantidades a devolver</p>
                            {receipt.items.map((item, index) => {
                                const returnable = returnableFor(index);
                                const productUuid = productUuids[index];

                                return (
                                    <div
                                        key={index}
                                        className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-neutral-800 bg-neutral-950/40 p-3"
                                    >
                                        <div>
                                            <p className="text-sm font-medium">{item.product_name}</p>
                                            <p className="text-xs text-neutral-500">
                                                {item.sku} · Vendido {Number(item.quantity).toLocaleString('es', { maximumFractionDigits: 3 })} ·
                                                Disponible {returnable.toLocaleString('es', { maximumFractionDigits: 3 })}
                                                {!productUuid ? ' · Producto no disponible localmente' : ''}
                                            </p>
                                        </div>
                                        <input
                                            type="number"
                                            data-testid={`pos-return-qty-${index}`}
                                            min="0"
                                            max={returnable}
                                            step="0.001"
                                            value={quantities[index] ?? ''}
                                            onChange={(event) => setQuantities((current) => ({ ...current, [index]: event.target.value }))}
                                            disabled={processing || !productUuid || returnable <= 0}
                                            placeholder="0"
                                            className="h-10 w-28 rounded-lg border border-neutral-700 bg-neutral-950 px-3 text-right font-mono text-sm text-neutral-100 focus:border-emerald-500 focus:outline-none disabled:opacity-40"
                                        />
                                    </div>
                                );
                            })}
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <label htmlFor="pos-return-method" className="grid gap-2 text-sm font-medium text-neutral-300">
                                Método de reembolso
                                <select
                                    id="pos-return-method"
                                    data-testid="pos-return-method"
                                    value={refundMethod}
                                    onChange={(event) => setRefundMethod(event.target.value)}
                                    disabled={processing || allowedMethods.length === 0}
                                    className="h-10 w-full rounded-lg border border-neutral-700 bg-neutral-950 px-3 text-sm text-neutral-100 focus:border-emerald-500 focus:outline-none disabled:opacity-50"
                                >
                                    {allowedMethods.map((method) => (
                                        <option key={method} value={method}>
                                            {paymentMethodLabel(method)}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <label htmlFor="pos-return-notes" className="grid gap-2 text-sm font-medium text-neutral-300">
                                Notas (opcional)
                                <input
                                    id="pos-return-notes"
                                    data-testid="pos-return-notes"
                                    value={notes}
                                    onChange={(event) => setNotes(event.target.value)}
                                    disabled={processing}
                                    maxLength={1000}
                                    placeholder="Motivo de la devolución"
                                    className="h-10 w-full rounded-lg border border-neutral-700 bg-neutral-950 px-3 text-sm text-neutral-100 focus:border-emerald-500 focus:outline-none disabled:opacity-50"
                                />
                            </label>
                        </div>

                        <div className="space-y-1 rounded-xl border border-neutral-800 bg-neutral-950/60 p-4 text-sm">
                            <div className="flex justify-between text-neutral-400">
                                <span>Subtotal</span>
                                <span>{money(totals.subtotal)}</span>
                            </div>
                            <div className="flex justify-between text-neutral-400">
                                <span>Impuestos</span>
                                <span>{money(totals.tax_total)}</span>
                            </div>
                            {Math.abs(totals.adjustment_amount) > 0.001 && (
                                <div className="flex justify-between text-neutral-400" data-testid="pos-return-adjustment">
                                    <span>Ajuste a la cuenta (proporcional)</span>
                                    <span>{money(totals.adjustment_amount)}</span>
                                </div>
                            )}
                            <div className="flex justify-between border-t border-neutral-800 pt-2 text-lg font-semibold">
                                <span>Total a reembolsar</span>
                                <span>{money(totals.total)}</span>
                            </div>
                        </div>

                        <button
                            type="submit"
                            data-testid="pos-return-submit"
                            disabled={processing || selectedLines.length === 0 || !cashSessionOpen || allowedMethods.length === 0}
                            className="h-12 w-full rounded-xl bg-emerald-500 text-sm font-semibold text-neutral-950 hover:bg-emerald-400 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {processing ? 'Registrando devolución…' : 'Registrar devolución'}
                        </button>
                    </form>
                )}
            </div>
        </div>
    );
}
