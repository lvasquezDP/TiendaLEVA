import { X } from 'lucide-react';
import { FormEventHandler, useEffect, useMemo, useState } from 'react';
import {
    calculateExpectedCash,
    cashMovementEffect,
    cashMovementTypeLabel,
    getLocalCashMovements,
    roundMoney,
} from '../cash';
import type { PosCashMovementLocal } from '../db';
import { formatDateTime, formatMoney } from '../pricing';
import type { PosCashMovementType, PosCashSessionLocal } from '../types';

interface CashMovementModalProps {
    session: PosCashSessionLocal;
    currency: string;
    busy: boolean;
    onClose: () => void;
    onSubmit: (data: { type: PosCashMovementType; amount: string; reason: string }) => Promise<void> | void;
}

const movementTypes: PosCashMovementType[] = ['withdrawal', 'deposit', 'adjustment'];

function statusLabel(status: PosCashMovementLocal['status']): string {
    switch (status) {
        case 'accepted':
            return 'Sincronizado';
        case 'rejected':
            return 'Rechazado';
        default:
            return 'Pendiente';
    }
}

export default function CashMovementModal({ session, currency, busy, onClose, onSubmit }: CashMovementModalProps) {
    const [type, setType] = useState<PosCashMovementType>('withdrawal');
    const [amount, setAmount] = useState('');
    const [reason, setReason] = useState('');
    const [expected, setExpected] = useState<number | null>(null);
    const [movements, setMovements] = useState<PosCashMovementLocal[]>([]);
    const [error, setError] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);

    const load = async () => {
        const [expectedAmount, rows] = await Promise.all([calculateExpectedCash(session), getLocalCashMovements(session.uuid)]);
        setExpected(expectedAmount);
        setMovements(rows);
    };

    useEffect(() => {
        let cancelled = false;

        void (async () => {
            const [expectedAmount, rows] = await Promise.all([calculateExpectedCash(session), getLocalCashMovements(session.uuid)]);

            if (!cancelled) {
                setExpected(expectedAmount);
                setMovements(rows);
            }
        })();

        return () => {
            cancelled = true;
        };
    }, [session]);

    const parsedAmount = Number(amount.trim().replace(',', '.'));
    const amountIsValid = amount.trim() !== '' && Number.isFinite(parsedAmount);

    const preview = useMemo(() => {
        if (expected === null || !amountIsValid) {
            return { effect: null as number | null, expectedAfter: null as number | null };
        }

        const effect = cashMovementEffect(type, parsedAmount);

        return {
            effect,
            expectedAfter: roundMoney(expected + effect),
        };
    }, [amountIsValid, expected, parsedAmount, type]);

    const disabled = busy || submitting;

    const submit: FormEventHandler = async (event) => {
        event.preventDefault();

        if (!amountIsValid) {
            setError('El monto del movimiento no es válido.');
            return;
        }

        if (type === 'withdrawal' || type === 'deposit') {
            if (parsedAmount <= 0) {
                setError('El monto debe ser mayor que cero.');
                return;
            }
        } else if (Math.abs(parsedAmount) < 0.005) {
            setError('El ajuste no puede ser cero.');
            return;
        }

        if (reason.trim() === '') {
            setError('El motivo del movimiento es obligatorio.');
            return;
        }

        setError(null);
        setSubmitting(true);

        try {
            await onSubmit({
                type,
                amount: amount.trim().replace(',', '.'),
                reason: reason.trim(),
            });
        } catch (submitError) {
            setError(submitError instanceof Error ? submitError.message : 'No se pudo registrar el movimiento de efectivo.');
            await load();
        } finally {
            setSubmitting(false);
        }
    };

    const movementEffectLabel = (movement: PosCashMovementLocal): string => {
        const effect = cashMovementEffect(movement.type, movement.amount);

        return `${effect >= 0 ? '+' : '-'}${formatMoney(Math.abs(effect), currency)}`;
    };

    return (
        <div className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/75 p-4 backdrop-blur-sm sm:items-center">
            <div
                className="w-full max-w-xl rounded-2xl border border-neutral-800 bg-neutral-900 shadow-2xl"
                role="dialog"
                aria-modal="true"
                aria-label="Movimiento de efectivo"
            >
                <div className="flex items-center justify-between border-b border-neutral-800 px-5 py-4">
                    <div>
                        <p className="text-xs tracking-wide text-neutral-400 uppercase">Sesión de caja</p>
                        <h2 className="text-lg font-semibold">Movimiento de efectivo</h2>
                    </div>
                    <button
                        type="button"
                        data-testid="pos-cash-movement-close"
                        onClick={onClose}
                        disabled={disabled}
                        className="rounded-lg p-2 text-neutral-400 hover:bg-neutral-800 hover:text-neutral-100 disabled:opacity-40"
                        aria-label="Cerrar"
                    >
                        <X className="size-5" />
                    </button>
                </div>

                <div className="max-h-[80vh] space-y-4 overflow-y-auto p-5">
                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid gap-2 rounded-xl border border-neutral-800 bg-neutral-950/60 p-4 text-sm">
                            <div className="flex justify-between text-neutral-400">
                                <span>Esperado actual</span>
                                <span>{expected === null ? 'Calculando…' : formatMoney(expected, currency)}</span>
                            </div>
                            <div className="flex justify-between text-neutral-400">
                                <span>Efecto del movimiento</span>
                                <span>
                                    {preview.effect === null
                                        ? '—'
                                        : `${preview.effect >= 0 ? '+' : '-'}${formatMoney(Math.abs(preview.effect), currency)}`}
                                </span>
                            </div>
                            <div className="flex justify-between border-t border-neutral-800 pt-2 font-semibold text-neutral-100">
                                <span>Esperado después del movimiento</span>
                                <span>
                                    {preview.expectedAfter === null ? '—' : formatMoney(preview.expectedAfter, currency)}
                                </span>
                            </div>
                        </div>

                        {error && (
                            <div
                                data-testid="pos-cash-movement-error"
                                className="rounded-lg border border-red-500/40 bg-red-500/10 px-3 py-2 text-sm text-red-300"
                            >
                                {error}
                            </div>
                        )}

                        <div className="grid gap-3 sm:grid-cols-2">
                            <label htmlFor="pos-cash-movement-type" className="grid gap-2 text-sm font-medium text-neutral-300">
                                Tipo
                                <select
                                    id="pos-cash-movement-type"
                                    data-testid="pos-cash-movement-type"
                                    value={type}
                                    onChange={(event) => {
                                        setType(event.target.value as PosCashMovementType);
                                        setError(null);
                                    }}
                                    disabled={disabled}
                                    className="h-11 rounded-xl border border-neutral-700 bg-neutral-950 px-3 text-sm text-neutral-100 focus:border-emerald-500 focus:outline-none disabled:opacity-50"
                                >
                                    {movementTypes.map((movementType) => (
                                        <option key={movementType} value={movementType}>
                                            {cashMovementTypeLabel(movementType)}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <label htmlFor="pos-cash-movement-amount" className="grid gap-2 text-sm font-medium text-neutral-300">
                                Monto
                                <input
                                    id="pos-cash-movement-amount"
                                    data-testid="pos-cash-movement-amount"
                                    value={amount}
                                    onChange={(event) => {
                                        setAmount(event.target.value);
                                        setError(null);
                                    }}
                                    inputMode="decimal"
                                    placeholder="0.00"
                                    disabled={disabled}
                                    autoFocus
                                    className="h-11 w-full rounded-xl border border-neutral-700 bg-neutral-950 px-3 text-right font-mono text-base text-neutral-100 focus:border-emerald-500 focus:outline-none disabled:opacity-50"
                                />
                            </label>
                        </div>

                        <p className="text-xs text-neutral-500">
                            {type === 'adjustment'
                                ? 'Para ajustes usa un monto negativo si el efectivo disminuye (por ejemplo -25.00).'
                                : 'El retiro resta efectivo del esperado; el depósito lo suma.'}
                        </p>

                        <label htmlFor="pos-cash-movement-reason" className="grid gap-2 text-sm font-medium text-neutral-300">
                            Motivo
                            <input
                                id="pos-cash-movement-reason"
                                data-testid="pos-cash-movement-reason"
                                value={reason}
                                onChange={(event) => {
                                    setReason(event.target.value);
                                    setError(null);
                                }}
                                maxLength={255}
                                disabled={disabled}
                                placeholder={type === 'withdrawal' ? 'Retiro a bóveda' : type === 'deposit' ? 'Cambio adicional' : 'Conteo físico'}
                                className="h-11 w-full rounded-xl border border-neutral-700 bg-neutral-950 px-3 text-sm text-neutral-100 focus:border-emerald-500 focus:outline-none disabled:opacity-50"
                            />
                        </label>

                        <div className="flex flex-wrap justify-end gap-2">
                            <button
                                type="button"
                                data-testid="pos-cash-movement-cancel"
                                onClick={onClose}
                                disabled={disabled}
                                className="h-11 rounded-xl border border-neutral-700 px-4 text-sm font-medium text-neutral-300 hover:border-neutral-500 disabled:opacity-50"
                            >
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                data-testid="pos-cash-movement-submit"
                                disabled={disabled || expected === null}
                                className="h-11 rounded-xl bg-emerald-500 px-5 text-sm font-semibold text-neutral-950 transition-colors hover:bg-emerald-400 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {disabled ? 'Registrando…' : 'Registrar movimiento'}
                            </button>
                        </div>
                    </form>

                    <section className="rounded-xl border border-neutral-800 bg-neutral-950/60 p-3">
                        <h3 className="mb-2 text-xs font-semibold tracking-wide text-neutral-400 uppercase">Movimientos de esta caja</h3>
                        {movements.length === 0 ? (
                            <p className="text-sm text-neutral-500">Aún no hay movimientos manuales en esta sesión.</p>
                        ) : (
                            <ul className="max-h-52 space-y-2 overflow-y-auto">
                                {movements.map((movement) => (
                                    <li
                                        key={movement.uuid}
                                        data-testid={`pos-cash-movement-row-${movement.uuid}`}
                                        className="flex flex-wrap items-start justify-between gap-2 rounded-lg border border-neutral-800 bg-neutral-900/50 px-3 py-2 text-sm"
                                    >
                                        <div className="min-w-0">
                                            <p className="font-medium text-neutral-100">
                                                {cashMovementTypeLabel(movement.type)} · {formatDateTime(movement.occurred_at)}
                                            </p>
                                            <p className="truncate text-xs text-neutral-400">{movement.reason}</p>
                                            {movement.cashier_name && <p className="text-[11px] text-neutral-500">{movement.cashier_name}</p>}
                                            {movement.error && <p className="text-xs text-red-300">{movement.error}</p>}
                                        </div>
                                        <div className="shrink-0 text-right">
                                            <p
                                                className={`font-semibold ${
                                                    cashMovementEffect(movement.type, movement.amount) >= 0 ? 'text-emerald-300' : 'text-amber-300'
                                                }`}
                                            >
                                                {movementEffectLabel(movement)}
                                            </p>
                                            <p
                                                className={`text-[11px] ${
                                                    movement.status === 'rejected'
                                                        ? 'text-red-300'
                                                        : movement.status === 'pending'
                                                          ? 'text-amber-300'
                                                          : 'text-neutral-500'
                                                }`}
                                            >
                                                {statusLabel(movement.status)}
                                            </p>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            </div>
        </div>
    );
}
