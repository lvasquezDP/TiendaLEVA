import { formatDateTime, formatMoney } from '../pricing';
import type { PosCashSessionLocal } from '../types';

interface CashClosedSummaryModalProps {
    session: PosCashSessionLocal;
    currency: string;
    busy: boolean;
    onNewSession: () => Promise<void> | void;
}

export default function CashClosedSummaryModal({ session, currency, busy, onNewSession }: CashClosedSummaryModalProps) {
    const difference = session.difference !== null && session.difference !== undefined ? Number(session.difference) : null;
    const differenceZero = difference !== null && Math.abs(difference) < 0.005;

    const syncLabel =
        session.sync_status === 'synced'
            ? 'Cierre sincronizado'
            : session.sync_status === 'rejected'
              ? 'Cierre rechazado por el servidor'
              : 'Cierre en cola de envío';

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-sm">
            <div
                className="w-full max-w-md rounded-2xl border border-neutral-800 bg-neutral-900 p-6 shadow-2xl"
                role="dialog"
                aria-modal="true"
                aria-label="Caja cerrada"
            >
                <p className="text-xs font-semibold tracking-[0.2em] text-emerald-400 uppercase">Sesión de caja</p>
                <h2 className="mt-1 text-xl font-semibold">Caja cerrada</h2>
                <p className="mt-1 text-xs text-neutral-500">Cerrada el {formatDateTime(session.closed_at)}</p>
                {(session.opened_by_name || session.closed_by_name) && (
                    <p className="mt-1 text-xs text-neutral-500">
                        {session.opened_by_name ? `Abrió: ${session.opened_by_name}` : ''}
                        {session.closed_by_name ? ` · Cerró: ${session.closed_by_name}` : ''}
                    </p>
                )}

                <div className="mt-4 grid gap-2 rounded-xl border border-neutral-800 bg-neutral-950/60 p-4 text-sm">
                    <div className="flex justify-between text-neutral-400">
                        <span>Fondo inicial</span>
                        <span>{formatMoney(Number(session.opening_amount), currency)}</span>
                    </div>
                    <div className="flex justify-between text-neutral-400">
                        <span>Esperado</span>
                        <span>{formatMoney(Number(session.expected_amount ?? 0), currency)}</span>
                    </div>
                    <div className="flex justify-between text-neutral-400">
                        <span>Contado</span>
                        <span>{formatMoney(Number(session.counted_amount ?? 0), currency)}</span>
                    </div>
                    <div className="flex justify-between border-t border-neutral-800 pt-2 font-semibold">
                        <span>Diferencia</span>
                        <span
                            className={
                                differenceZero ? 'text-emerald-400' : difference !== null && difference > 0 ? 'text-amber-300' : 'text-red-400'
                            }
                        >
                            {difference === null ? '—' : formatMoney(difference, currency)}
                        </span>
                    </div>
                </div>

                {session.notes && <p className="mt-3 text-sm whitespace-pre-line text-neutral-400">{session.notes}</p>}

                <div
                    className={`mt-4 rounded-lg border px-3 py-2 text-sm ${
                        session.sync_status === 'rejected'
                            ? 'border-red-500/40 bg-red-500/10 text-red-300'
                            : session.sync_status === 'synced'
                              ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                              : 'border-amber-500/40 bg-amber-500/10 text-amber-300'
                    }`}
                >
                    <p className="font-medium">{syncLabel}</p>
                    {session.sync_error && <p className="mt-1">{session.sync_error}</p>}
                    {session.sync_status === 'pending' && (
                        <p className="mt-1 text-xs opacity-80">Se enviará automáticamente al reconectar o al pulsar Sincronizar.</p>
                    )}
                </div>

                <button
                    type="button"
                    data-testid="pos-cash-new-session"
                    onClick={() => void onNewSession()}
                    disabled={busy}
                    className="mt-5 h-12 w-full rounded-xl bg-emerald-500 font-semibold text-neutral-950 transition-colors hover:bg-emerald-400 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    Abrir nueva caja
                </button>
            </div>
        </div>
    );
}
