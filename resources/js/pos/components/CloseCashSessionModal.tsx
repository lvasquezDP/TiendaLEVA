import { X } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';
import { calculateCashMovementsTotal, calculateCashSalesTotal, calculateExpectedCash, roundMoney } from '../cash';
import { formatDateTime, formatMoney } from '../pricing';
import type { PosCashSessionLocal } from '../types';

interface CloseCashSessionModalProps {
    session: PosCashSessionLocal;
    currency: string;
    busy: boolean;
    onClose: () => void;
    onConfirm: (countedAmount: string, notes: string) => Promise<void> | void;
}

export default function CloseCashSessionModal({ session, currency, busy, onClose, onConfirm }: CloseCashSessionModalProps) {
    const [expected, setExpected] = useState<number | null>(null);
    const [cashSales, setCashSales] = useState<number | null>(null);
    const [movementsNet, setMovementsNet] = useState<number | null>(null);
    const [counted, setCounted] = useState('');
    const [notes, setNotes] = useState('');
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        let cancelled = false;

        (async () => {
            const expectedAmount = await calculateExpectedCash(session);
            const salesAmount = await calculateCashSalesTotal(session.uuid);
            const movementAmount = await calculateCashMovementsTotal(session.uuid);

            if (!cancelled) {
                setExpected(expectedAmount);
                setCashSales(salesAmount);
                setMovementsNet(movementAmount);
            }
        })();

        return () => {
            cancelled = true;
        };
    }, [session]);

    const parsedCounted = Number(counted.replace(',', '.'));
    const countedValid = counted.trim() !== '' && Number.isFinite(parsedCounted) && parsedCounted >= 0;
    const previewDifference = countedValid && expected !== null ? roundMoney(parsedCounted - expected) : null;
    const differenceZero = previewDifference !== null && Math.abs(previewDifference) < 0.005;

    const submit: FormEventHandler = async (event) => {
        event.preventDefault();

        if (!countedValid) {
            setError('El efectivo contado debe ser un número mayor o igual a cero.');
            return;
        }

        setError(null);
        await onConfirm(counted.trim().replace(',', '.'), notes);
    };

    return (
        <div className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/75 p-4 backdrop-blur-sm sm:items-center">
            <div
                className="w-full max-w-lg rounded-2xl border border-neutral-800 bg-neutral-900 shadow-2xl"
                role="dialog"
                aria-modal="true"
                aria-label="Cerrar caja"
            >
                <div className="flex items-center justify-between border-b border-neutral-800 px-5 py-4">
                    <div>
                        <p className="text-xs tracking-wide text-neutral-400 uppercase">Sesión de caja</p>
                        <h2 className="text-lg font-semibold">Cerrar caja y hacer arqueo</h2>
                        <p className="text-xs text-neutral-500">Abierta el {formatDateTime(session.opened_at)}</p>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={busy}
                        className="rounded-lg p-2 text-neutral-400 hover:bg-neutral-800 hover:text-neutral-100 disabled:opacity-40"
                        aria-label="Cerrar"
                    >
                        <X className="size-5" />
                    </button>
                </div>

                <form onSubmit={submit} className="space-y-4 p-5">
                    <div className="grid gap-2 rounded-xl border border-neutral-800 bg-neutral-950/60 p-4 text-sm">
                        <div className="flex justify-between text-neutral-400">
                            <span>Fondo inicial</span>
                            <span>{formatMoney(Number(session.opening_amount), currency)}</span>
                        </div>
                        <div className="flex justify-between text-neutral-400">
                            <span>Ventas en efectivo (netas)</span>
                            <span>{cashSales === null ? 'Calculando…' : formatMoney(cashSales, currency)}</span>
                        </div>
                        <div className="flex justify-between text-neutral-400">
                            <span>Movimientos de efectivo</span>
                            <span>{movementsNet === null ? 'Calculando…' : formatMoney(movementsNet, currency)}</span>
                        </div>
                        <div className="flex justify-between border-t border-neutral-800 pt-2 font-semibold text-neutral-100">
                            <span>Esperado en caja</span>
                            <span>{expected === null ? 'Calculando…' : formatMoney(expected, currency)}</span>
                        </div>
                    </div>

                    {(error ?? null) && (
                        <div className="rounded-lg border border-red-500/40 bg-red-500/10 px-3 py-2 text-sm text-red-300">{error}</div>
                    )}

                    <label htmlFor="pos-cash-counted" className="grid gap-2 text-sm font-medium text-neutral-300">
                        Efectivo contado
                        <input
                            id="pos-cash-counted"
                            data-testid="pos-cash-counted-input"
                            value={counted}
                            onChange={(event) => setCounted(event.target.value)}
                            inputMode="decimal"
                            autoFocus
                            disabled={busy}
                            placeholder="0.00"
                            className="h-14 w-full rounded-xl border border-neutral-700 bg-neutral-950 px-4 text-right font-mono text-2xl text-neutral-100 focus:border-emerald-500 focus:outline-none disabled:opacity-50"
                        />
                    </label>

                    <div className="flex items-center justify-between text-sm">
                        <span className="text-neutral-400">Diferencia</span>
                        <span
                            className={
                                previewDifference === null
                                    ? 'text-neutral-500'
                                    : differenceZero
                                      ? 'font-semibold text-emerald-400'
                                      : previewDifference > 0
                                        ? 'font-semibold text-amber-300'
                                        : 'font-semibold text-red-400'
                            }
                        >
                            {previewDifference === null ? '—' : formatMoney(previewDifference, currency)}
                        </span>
                    </div>

                    <label htmlFor="pos-cash-notes" className="grid gap-2 text-sm font-medium text-neutral-300">
                        Notas de cierre (opcional)
                        <textarea
                            id="pos-cash-notes"
                            data-testid="pos-cash-notes-input"
                            value={notes}
                            onChange={(event) => setNotes(event.target.value)}
                            disabled={busy}
                            rows={2}
                            maxLength={1000}
                            className="w-full rounded-xl border border-neutral-700 bg-neutral-950 px-3 py-2 text-sm text-neutral-100 focus:border-emerald-500 focus:outline-none disabled:opacity-50"
                        />
                    </label>

                    <div className="flex flex-wrap justify-end gap-2">
                        <button
                            type="button"
                            onClick={onClose}
                            disabled={busy}
                            data-testid="pos-cash-close-cancel"
                            className="h-11 rounded-xl border border-neutral-700 px-4 text-sm font-medium text-neutral-300 hover:border-neutral-500 disabled:opacity-50"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            data-testid="pos-cash-close-submit"
                            disabled={busy || expected === null}
                            className="h-11 rounded-xl bg-emerald-500 px-5 text-sm font-semibold text-neutral-950 transition-colors hover:bg-emerald-400 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {busy ? 'Cerrando caja…' : 'Cerrar caja'}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}
