import { X } from 'lucide-react';
import { FormEventHandler, useState } from 'react';
import { formatMoney, round2 } from '../pricing';
import type { PosSalePaymentPayload } from '../types';
import NumericKeypad from './NumericKeypad';

interface PaymentRow {
    id: PaymentMethod;
    method: PaymentMethod;
    amount: string;
    received: string;
    reference: string;
}

export interface PaymentSubmission {
    payments: PosSalePaymentPayload[];
    cashReceived: string | null;
    change: string | null;
    tipAmount: string;
}

export type PaymentMethod = 'cash' | 'card' | 'transfer';

export interface PaymentSubmission {
    payments: PosSalePaymentPayload[];
    cashReceived: string | null;
    change: string | null;
    tipAmount: string;
}

interface PaymentModalProps {
    total: number;
    currency: string;
    submitting: boolean;
    error: string | null;
    initialMethod?: PaymentMethod;
    onSubmit: (submission: PaymentSubmission) => void;
    onClose: () => void;
}

const methodLabels: Record<PaymentMethod, string> = {
    cash: 'Efectivo',
    card: 'Tarjeta',
    transfer: 'Transferencia',
};

const allMethods: PaymentMethod[] = ['cash', 'card', 'transfer'];

function sanitizeDecimal(value: string): string {
    const cleaned = value.replace(',', '.').replace(/[^0-9.]/g, '');
    const [integer = '', ...rest] = cleaned.split('.');
    const decimals = rest.join('');

    return rest.length > 0 ? `${integer}.${decimals.slice(0, 2)}` : integer;
}

export default function PaymentModal({ total, currency, submitting, error, initialMethod = 'cash', onSubmit, onClose }: PaymentModalProps) {
    const [tipRaw, setTipRaw] = useState('');
    const tip = round2(Math.max(0, Number(tipRaw.replace(',', '.')) || 0));
    const payableTotal = round2(total + tip);
    const [rows, setRows] = useState<PaymentRow[]>([
        { id: initialMethod, method: initialMethod, amount: total.toFixed(2), received: '', reference: '' },
    ]);
    const [activeField, setActiveField] = useState<{ rowId: PaymentMethod; field: 'amount' | 'received' } | null>({
        rowId: initialMethod,
        field: initialMethod === 'cash' ? 'received' : 'amount',
    });

    const sum = round2(rows.reduce((acc, row) => acc + (Number(row.amount) || 0), 0));
    const remaining = round2(payableTotal - sum);
    const cashRow = rows.find((row) => row.method === 'cash');
    const cashApplied = Number(cashRow?.amount || 0);
    const receivedRaw = cashRow?.received ?? '';
    const received = receivedRaw === '' ? cashApplied : Number(receivedRaw);
    const change = round2(received - cashApplied);
    const receivedInsufficient = cashRow !== undefined && receivedRaw !== '' && change < -0.001;
    const exact = Math.round(sum * 100) === Math.round(payableTotal * 100);
    const rowsValid = rows.every((row) => row.amount !== '' && Number(row.amount) >= 0) && rows.some((row) => Number(row.amount) > 0);
    const canSubmit = !submitting && exact && rowsValid && !receivedInsufficient;

    const updateTip = (value: string) => {
        const sanitized = sanitizeDecimal(value);
        const nextTip = round2(Math.max(0, Number(sanitized) || 0));
        const nextPayable = round2(total + nextTip);
        const previousPayable = payableTotal;

        setTipRaw(sanitized);
        setRows((current) => {
            const currentSum = round2(current.reduce((acc, row) => acc + (Number(row.amount) || 0), 0));

            if (current.length === 0 || Math.abs(currentSum - previousPayable) >= 0.005) {
                return current;
            }

            const delta = round2(nextPayable - previousPayable);
            const firstAmount = Math.max(0, round2(Number(current[0].amount || 0) + delta));

            return current.map((row, index) => (index === 0 ? { ...row, amount: firstAmount.toFixed(2) } : row));
        });
    };

    const updateRow = (id: PaymentMethod, patch: Partial<PaymentRow>) => {
        setRows((current) => current.map((row) => (row.id === id ? { ...row, ...patch } : row)));
    };

    const addMethod = (method: PaymentMethod) => {
        if (rows.some((row) => row.method === method)) {
            setActiveField({ rowId: method, field: method === 'cash' ? 'received' : 'amount' });
            return;
        }

        const missing = remaining > 0 ? remaining.toFixed(2) : '';
        setRows((current) => [...current, { id: method, method, amount: missing, received: '', reference: '' }]);
        setActiveField({ rowId: method, field: method === 'cash' ? 'received' : 'amount' });
    };

    const removeMethod = (method: PaymentMethod) => {
        if (rows.length === 1) {
            return;
        }

        setRows((current) => current.filter((row) => row.method !== method));

        if (activeField?.rowId === method) {
            setActiveField(null);
        }
    };

    const handleKeypad = (key: string) => {
        if (!activeField) {
            return;
        }

        const row = rows.find((candidate) => candidate.id === activeField.rowId);

        if (!row) {
            return;
        }

        const current = activeField.field === 'amount' ? row.amount : row.received;
        let next: string;

        if (key === 'C') {
            next = '';
        } else if (key === '⌫') {
            next = current.slice(0, -1);
        } else if (key === '.') {
            next = current.includes('.') ? current : current === '' ? '0.' : `${current}.`;
        } else {
            next = current === '0' ? key : `${current}${key}`;
        }

        if (next.length > 12) {
            return;
        }

        if (activeField.field === 'amount') {
            updateRow(row.id, { amount: next });
        } else {
            updateRow(row.id, { received: next });
        }
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (!canSubmit) {
            return;
        }

        const payments: PosSalePaymentPayload[] = rows
            .filter((row) => Number(row.amount) > 0)
            .map((row) => ({
                method: row.method,
                amount: Number(row.amount).toFixed(2),
                reference: row.reference.trim() === '' ? null : row.reference.trim(),
            }));

        const cashReceived = cashRow ? (receivedRaw === '' ? Number(cashRow.amount).toFixed(2) : Number(receivedRaw).toFixed(2)) : null;
        const changeValue = cashRow ? change.toFixed(2) : null;

        onSubmit({ payments, cashReceived, change: changeValue, tipAmount: tip.toFixed(2) });
    };

    return (
        <div className="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-black/70 p-4 backdrop-blur-sm sm:items-center">
            <form
                onSubmit={submit}
                className="w-full max-w-3xl rounded-2xl border border-neutral-800 bg-neutral-900 shadow-2xl"
                role="dialog"
                aria-modal="true"
                aria-label="Cobrar venta"
            >
                <div className="flex items-center justify-between border-b border-neutral-800 px-5 py-4">
                    <div>
                        <p className="text-xs tracking-wide text-neutral-400 uppercase">Cobrar</p>
                        <h2 className="text-2xl font-semibold">{formatMoney(payableTotal, currency)}</h2>
                        {tip > 0 && (
                            <p className="text-xs text-neutral-400">
                                Productos {formatMoney(total, currency)} + propina {formatMoney(tip, currency)}
                            </p>
                        )}
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={submitting}
                        className="rounded-lg p-2 text-neutral-400 hover:bg-neutral-800 hover:text-neutral-100"
                        aria-label="Cerrar"
                    >
                        <X className="size-5" />
                    </button>
                </div>

                <div className="grid gap-5 p-5 md:grid-cols-[1fr_260px]">
                    <div className="space-y-3">
                        <label className="grid gap-1 text-xs text-neutral-400">
                            Propina (opcional)
                            <input
                                data-testid="pos-tip-input"
                                value={tipRaw}
                                onChange={(event) => updateTip(event.target.value)}
                                inputMode="decimal"
                                autoComplete="off"
                                placeholder="0.00"
                                className="h-11 w-full rounded-lg border border-neutral-700 bg-neutral-950 px-3 text-right text-lg font-semibold text-neutral-100 focus:border-emerald-500 focus:outline-none"
                            />
                        </label>

                        {rows.map((row) => (
                            <div key={row.id} className="rounded-xl border border-neutral-800 bg-neutral-950/60 p-3">
                                <div className="flex items-center justify-between gap-2">
                                    <p className="font-medium">{methodLabels[row.method]}</p>
                                    {rows.length > 1 && (
                                        <button
                                            type="button"
                                            onClick={() => removeMethod(row.method)}
                                            className="text-xs text-neutral-400 hover:text-red-300"
                                        >
                                            Quitar
                                        </button>
                                    )}
                                </div>

                                <div className="mt-2 grid gap-2 sm:grid-cols-2">
                                    <label className="grid gap-1 text-xs text-neutral-400">
                                        Monto
                                        <input
                                            value={row.amount}
                                            onChange={(event) => updateRow(row.method, { amount: sanitizeDecimal(event.target.value) })}
                                            onFocus={() => setActiveField({ rowId: row.method, field: 'amount' })}
                                            inputMode="decimal"
                                            autoComplete="off"
                                            className="h-11 rounded-lg border border-neutral-700 bg-neutral-950 px-3 text-right text-lg font-semibold text-neutral-100 focus:border-emerald-500 focus:outline-none"
                                        />
                                    </label>

                                    {row.method === 'cash' ? (
                                        <label className="grid gap-1 text-xs text-neutral-400">
                                            Efectivo recibido
                                            <input
                                                data-testid="pos-received-input"
                                                value={row.received}
                                                onChange={(event) => updateRow(row.method, { received: sanitizeDecimal(event.target.value) })}
                                                onFocus={() => setActiveField({ rowId: row.method, field: 'received' })}
                                                inputMode="decimal"
                                                autoComplete="off"
                                                placeholder={cashRow ? Number(cashRow.amount || 0).toFixed(2) : '0.00'}
                                                className="h-11 rounded-lg border border-neutral-700 bg-neutral-950 px-3 text-right text-lg font-semibold text-neutral-100 focus:border-emerald-500 focus:outline-none"
                                            />
                                        </label>
                                    ) : (
                                        <label className="grid gap-1 text-xs text-neutral-400">
                                            Referencia (opcional)
                                            <input
                                                value={row.reference}
                                                onChange={(event) => updateRow(row.method, { reference: event.target.value.slice(0, 120) })}
                                                maxLength={120}
                                                autoComplete="off"
                                                className="h-11 rounded-lg border border-neutral-700 bg-neutral-950 px-3 text-sm text-neutral-100 focus:border-emerald-500 focus:outline-none"
                                            />
                                        </label>
                                    )}
                                </div>
                            </div>
                        ))}

                        <div className="flex flex-wrap gap-2">
                            {allMethods
                                .filter((method) => !rows.some((row) => row.method === method))
                                .map((method) => (
                                    <button
                                        key={method}
                                        type="button"
                                        onClick={() => addMethod(method)}
                                        className="rounded-lg border border-dashed border-neutral-700 px-3 py-2 text-sm text-neutral-300 hover:border-emerald-500 hover:text-emerald-300"
                                    >
                                        + {methodLabels[method]}
                                    </button>
                                ))}
                        </div>

                        <div
                            className={`rounded-xl border px-4 py-3 text-sm ${
                                exact
                                    ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-300'
                                    : 'border-amber-500/40 bg-amber-500/10 text-amber-300'
                            }`}
                        >
                            {exact ? (
                                <span>Pago completo.</span>
                            ) : remaining > 0 ? (
                                <span>Falta: {formatMoney(remaining, currency)}</span>
                            ) : (
                                <span>Excede el total por: {formatMoney(Math.abs(remaining), currency)}</span>
                            )}
                        </div>
                    </div>

                    <div className="space-y-3">
                        {cashRow && (
                            <div className="rounded-xl border border-neutral-800 bg-neutral-950/60 p-3 text-sm">
                                <div className="flex justify-between text-neutral-400">
                                    <span>Efectivo recibido</span>
                                    <span>{formatMoney(received, currency)}</span>
                                </div>
                                <div
                                    data-testid="pos-change"
                                    className={`mt-1 flex justify-between font-semibold ${change < 0 ? 'text-red-300' : 'text-emerald-300'}`}
                                >
                                    <span>CAMBIO</span>
                                    <span>{formatMoney(change, currency)}</span>
                                </div>
                                {receivedInsufficient && (
                                    <p className="mt-1 text-xs text-red-300">El efectivo recibido es menor al monto en efectivo.</p>
                                )}
                            </div>
                        )}

                        <p className="text-[11px] text-neutral-500">Toca un campo de monto o recibido para usar el teclado numérico.</p>
                        <NumericKeypad onKey={handleKeypad} disabled={submitting} />
                    </div>
                </div>

                <div className="flex flex-wrap items-center justify-end gap-3 border-t border-neutral-800 px-5 py-4">
                    {error && (
                        <p className="mr-auto max-w-md rounded-lg border border-red-500/40 bg-red-500/10 px-3 py-2 text-sm text-red-300">{error}</p>
                    )}
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={submitting}
                        className="h-11 rounded-xl border border-neutral-700 px-4 text-sm font-medium text-neutral-200 hover:border-neutral-500"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        data-testid="pos-payment-submit"
                        disabled={!canSubmit}
                        className="h-11 rounded-xl bg-emerald-500 px-5 text-sm font-semibold text-neutral-950 hover:bg-emerald-400 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {submitting ? 'Registrando venta…' : `Cobrar ${formatMoney(payableTotal, currency)}`}
                    </button>
                </div>
            </form>
        </div>
    );
}
