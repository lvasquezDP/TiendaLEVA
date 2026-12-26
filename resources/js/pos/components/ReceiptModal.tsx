import { paymentMethodLabel } from '@/lib/sales';
import { Printer, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { getMeta, setMeta } from '../db';
import { describeReviewReason, formatDateTime, formatMoney } from '../pricing';
import type { PosReceipt } from '../types';

type ReceiptWidth = '58' | '80';

interface ReceiptModalProps {
    receipt: PosReceipt;
    currency: string;
    onClose: () => void;
}

function statusLabel(status: PosReceipt['status']): string {
    switch (status) {
        case 'accepted':
            return 'Venta registrada';
        case 'needs_review':
            return 'Requiere revisión';
        case 'queued':
            return 'En cola de envío';
        case 'rejected':
            return 'Venta rechazada';
    }
}

export default function ReceiptModal({ receipt, currency, onClose }: ReceiptModalProps) {
    const [width, setWidth] = useState<ReceiptWidth>('80');

    useEffect(() => {
        let cancelled = false;

        (async () => {
            const stored = await getMeta<ReceiptWidth>('receipt_width');

            if (!cancelled && (stored === '58' || stored === '80')) {
                setWidth(stored);
            }
        })();

        return () => {
            cancelled = true;
        };
    }, []);

    const changeWidth = async (next: ReceiptWidth) => {
        setWidth(next);
        await setMeta('receipt_width', next);
    };

    const money = (value: string | number) => formatMoney(Number(value), currency);

    return (
        <div className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/75 p-4 backdrop-blur-sm sm:items-center">
            <div
                className="w-full max-w-xl rounded-2xl border border-neutral-800 bg-neutral-900 shadow-2xl"
                role="dialog"
                aria-modal="true"
                aria-label={`Ticket ${receipt.folio}`}
            >
                <div className="no-print flex items-center justify-between border-b border-neutral-800 px-5 py-4">
                    <div>
                        <p className="text-xs tracking-wide text-neutral-400 uppercase">Ticket {receipt.folio}</p>
                        <h2 className="text-lg font-semibold">{statusLabel(receipt.status)}</h2>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="rounded-lg p-2 text-neutral-400 hover:bg-neutral-800 hover:text-neutral-100"
                        aria-label="Cerrar"
                    >
                        <X className="size-5" />
                    </button>
                </div>

                <div className="no-print space-y-3 px-5 pt-4">
                    {receipt.status === 'queued' && (
                        <div className="rounded-lg border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-sm text-amber-300">
                            Sin conexión: la venta quedó en cola y se enviará automáticamente al reconectar o con los reintentos en segundo plano.
                        </div>
                    )}

                    {receipt.status === 'rejected' && (
                        <div className="rounded-lg border border-red-500/40 bg-red-500/10 px-3 py-2 text-sm text-red-300">
                            <p className="font-medium">El servidor rechazó esta venta y no la guardó:</p>
                            {(receipt.rejection_errors ?? []).length > 0 && (
                                <ul className="mt-1 list-inside list-disc">
                                    {(receipt.rejection_errors ?? []).map((error, index) => (
                                        <li key={index}>{error}</li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    )}

                    {receipt.status === 'needs_review' && (
                        <div className="rounded-lg border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-sm text-amber-300">
                            <p className="font-medium">El servidor marcó esta venta para revisión:</p>
                            <ul className="mt-1 list-inside list-disc">
                                {receipt.review_reasons.map((reason, index) => (
                                    <li key={index}>{describeReviewReason(reason)}</li>
                                ))}
                            </ul>
                        </div>
                    )}

                    <div className="flex items-center justify-between gap-2 text-xs text-neutral-400">
                        <span>Ancho del ticket</span>
                        <div className="flex gap-1 rounded-lg border border-neutral-800 p-1">
                            {(['58', '80'] as const).map((option) => (
                                <button
                                    key={option}
                                    type="button"
                                    onClick={() => void changeWidth(option)}
                                    className={`rounded-md px-3 py-1 text-xs font-medium ${
                                        width === option ? 'bg-emerald-500 text-neutral-950' : 'text-neutral-300 hover:bg-neutral-800'
                                    }`}
                                >
                                    {option} mm
                                </button>
                            ))}
                        </div>
                    </div>
                </div>

                <div className="pos-print-area flex justify-center px-4 py-4">
                    <div
                        data-testid="pos-receipt"
                        className={`pos-receipt pos-receipt--${width} rounded-lg bg-white px-3 py-4 font-mono text-[11px] leading-snug text-black shadow-lg`}
                    >
                        <div className="text-center">
                            <p className="text-sm font-bold tracking-wide uppercase">{receipt.tenant_name ?? 'Tienda'}</p>
                            <p>{receipt.device_name}</p>
                            <p>{[receipt.branch_name, receipt.warehouse_name].filter(Boolean).join(' · ')}</p>
                        </div>

                        <div className="my-2 border-t border-dashed border-black" />

                        <div className="flex justify-between">
                            <span>Folio {receipt.folio}</span>
                            <span>{formatDateTime(receipt.sold_at)}</span>
                        </div>
                        {receipt.cashier_name && (
                            <div className="flex justify-between">
                                <span>Cajero</span>
                                <span>{receipt.cashier_name}</span>
                            </div>
                        )}

                        <div className="my-2 border-t border-dashed border-black" />

                        <table className="w-full">
                            <tbody>
                                {receipt.items.map((item, index) => (
                                    <tr key={index} className="align-top">
                                        <td className="pr-1 pb-1">
                                            <p className="font-semibold">{item.product_name}</p>
                                            <p>
                                                {Number(item.quantity).toLocaleString('es', { maximumFractionDigits: 3 })} x {money(item.unit_price)}
                                                {item.tax_included ? ' (IVA incl.)' : ''}
                                            </p>
                                            {item.discount_amount !== undefined && Number(item.discount_amount) > 0 && (
                                                <p>Descuento -{money(item.discount_amount)}</p>
                                            )}
                                        </td>
                                        <td className="pt-0 pb-1 text-right whitespace-nowrap">{money(item.line_total)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>

                        <div className="my-2 border-t border-dashed border-black" />

                        <div className="space-y-0.5">
                            <div className="flex justify-between">
                                <span>Subtotal</span>
                                <span>{money(receipt.subtotal)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span>Impuestos</span>
                                <span>{money(receipt.tax_total)}</span>
                            </div>
                            {Number(receipt.adjustment_amount ?? 0) !== 0 && (
                                <>
                                    <div className="flex justify-between" data-testid="receipt-adjustment">
                                        <span>Ajuste a la cuenta</span>
                                        <span>{money(receipt.adjustment_amount ?? '0.00')}</span>
                                    </div>
                                    {receipt.adjustment_reason && <p className="text-[10px]">Motivo: {receipt.adjustment_reason}</p>}
                                </>
                            )}
                            <div className="flex justify-between text-[13px] font-bold">
                                <span>TOTAL</span>
                                <span>{money(receipt.total)}</span>
                            </div>
                            {receipt.tip_amount !== undefined && Number(receipt.tip_amount) > 0 && (
                                <>
                                    <div className="flex justify-between">
                                        <span>Propina</span>
                                        <span>{money(receipt.tip_amount)}</span>
                                    </div>
                                    <div className="flex justify-between text-[13px] font-bold">
                                        <span>TOTAL A PAGAR</span>
                                        <span>{money(Number(receipt.total) + Number(receipt.tip_amount))}</span>
                                    </div>
                                </>
                            )}
                        </div>

                        <div className="my-2 border-t border-dashed border-black" />

                        <div className="space-y-0.5">
                            {receipt.payments.map((payment, index) => (
                                <div key={index} className="flex justify-between">
                                    <span>
                                        {paymentMethodLabel(payment.method)}
                                        {payment.reference ? ` (${payment.reference})` : ''}
                                    </span>
                                    <span>{money(payment.amount)}</span>
                                </div>
                            ))}
                            {receipt.cash_received && (
                                <div className="flex justify-between">
                                    <span>Recibido</span>
                                    <span>{money(receipt.cash_received)}</span>
                                </div>
                            )}
                            {receipt.change && (
                                <div className="flex justify-between font-semibold">
                                    <span>Cambio</span>
                                    <span>{money(receipt.change)}</span>
                                </div>
                            )}
                        </div>

                        {receipt.status !== 'accepted' && (
                            <p className="mt-2 text-center font-bold">
                                {receipt.status === 'queued'
                                    ? '** PENDIENTE DE ENVÍO **'
                                    : receipt.status === 'rejected'
                                      ? '** VENTA RECHAZADA **'
                                      : '** REQUIERE REVISION **'}
                            </p>
                        )}

                        {receipt.receipt_footer && (
                            <>
                                <div className="my-2 border-t border-dashed border-black" />
                                <p className="text-center whitespace-pre-line">{receipt.receipt_footer}</p>
                            </>
                        )}

                        <p className="mt-3 text-center">¡Gracias por su compra!</p>
                    </div>
                </div>

                <div className="no-print flex flex-wrap items-center justify-end gap-2 border-t border-neutral-800 px-5 py-4">
                    <button
                        type="button"
                        data-testid="pos-receipt-close"
                        onClick={onClose}
                        className="h-11 rounded-xl border border-neutral-700 px-4 text-sm font-medium text-neutral-200 hover:border-neutral-500"
                    >
                        Nueva venta
                    </button>
                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex h-11 items-center gap-2 rounded-xl bg-emerald-500 px-4 text-sm font-semibold text-neutral-950 hover:bg-emerald-400"
                    >
                        <Printer className="size-4" />
                        Imprimir ticket
                    </button>
                </div>
            </div>
        </div>
    );
}
