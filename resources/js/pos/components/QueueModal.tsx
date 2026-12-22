import { AlertTriangle, Clock, RefreshCw, Trash2, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { cashMovementEffect, cashMovementTypeLabel } from '../cash';
import { db, type PosCashEvent, type PosCashMovementLocal, type PosOutboxEntry, type PosReturnOutboxEntry } from '../db';
import {
    dismissReceipt,
    getStorageStatus,
    purgeOldReceipts,
    purgeRejectedReceipts,
    RECEIPT_RETENTION_DAYS,
    requestPersistentStorage,
    type StorageStatus,
} from '../maintenance';
import { describeReviewReason, formatDateTime, formatMoney } from '../pricing';
import type { PosReceipt, PosSyncStatus } from '../types';

interface QueueModalProps {
    currency: string;
    online: boolean;
    syncStatus: PosSyncStatus;
    refreshKey: number;
    onSync: () => void;
    onClose: () => void;
    onOutboxChanged: () => void;
}

interface QueueData {
    pendingSales: PosOutboxEntry[];
    pendingCash: PosCashEvent[];
    pendingMovements: PosCashMovementLocal[];
    pendingReturns: PosReturnOutboxEntry[];
    rejectedMovements: PosCashMovementLocal[];
    rejected: PosReceipt[];
    needsReview: PosReceipt[];
    acceptedCount: number;
    storage: StorageStatus;
}

const emptyData: QueueData = {
    pendingSales: [],
    pendingCash: [],
    pendingMovements: [],
    pendingReturns: [],
    rejectedMovements: [],
    rejected: [],
    needsReview: [],
    acceptedCount: 0,
    storage: { persisted: null, usage: null, quota: null },
};

function formatBytes(value: number | null): string {
    if (value === null || !Number.isFinite(value)) {
        return '—';
    }

    if (value < 1024 * 1024) {
        return `${Math.max(1, Math.round(value / 1024))} KB`;
    }

    return `${(value / (1024 * 1024)).toFixed(1)} MB`;
}

export default function QueueModal({ currency, online, syncStatus, refreshKey, onSync, onClose, onOutboxChanged }: QueueModalProps) {
    const [data, setData] = useState<QueueData>(emptyData);
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [now, setNow] = useState(() => Date.now());

    const money = (value: string | number) => formatMoney(Number(value), currency);

    const load = async () => {
        setLoading(true);

        try {
            const [pendingSales, pendingCash, movements, pendingReturns, receipts, storage] = await Promise.all([
                db.outbox.orderBy('created_at').toArray(),
                db.cash_events.orderBy('created_at').toArray(),
                db.cash_movements.toArray(),
                db.return_outbox.orderBy('created_at').toArray(),
                db.receipts.toArray(),
                getStorageStatus(),
            ]);

            const sortedReceipts = [...receipts].sort((left, right) => right.sold_at.localeCompare(left.sold_at));
            const sortedMovements = [...movements].sort((left, right) => left.seq - right.seq);

            setData({
                pendingSales,
                pendingCash,
                pendingMovements: sortedMovements.filter((movement) => movement.status === 'pending'),
                pendingReturns,
                rejectedMovements: sortedMovements.filter((movement) => movement.status === 'rejected'),
                rejected: sortedReceipts.filter((receipt) => receipt.status === 'rejected'),
                needsReview: sortedReceipts.filter((receipt) => receipt.status === 'needs_review'),
                acceptedCount: sortedReceipts.filter((receipt) => receipt.status === 'accepted').length,
                storage,
            });
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        void load();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [refreshKey]);

    useEffect(() => {
        if (!syncStatus.nextRetryAt) {
            return;
        }

        const timer = window.setInterval(() => setNow(Date.now()), 1000);

        return () => window.clearInterval(timer);
    }, [syncStatus.nextRetryAt]);

    const runAction = async (action: () => Promise<void>) => {
        setBusy(true);
        setNotice(null);

        try {
            await action();
            await load();
            onOutboxChanged();
        } finally {
            setBusy(false);
        }
    };

    const discardRejected = (receipt: PosReceipt) => {
        if (!window.confirm(`¿Descartar localmente el ticket rechazado ${receipt.folio}? El servidor no guardó esa venta.`)) {
            return;
        }

        void runAction(async () => {
            await dismissReceipt(receipt.uuid);
            setNotice(`Ticket ${receipt.folio} descartado.`);
        });
    };

    const clearRejected = () => {
        if (!window.confirm('¿Borrar todos los tickets rechazados guardados en esta terminal?')) {
            return;
        }

        void runAction(async () => {
            const removed = await purgeRejectedReceipts();
            setNotice(`${removed} ${removed === 1 ? 'ticket rechazado eliminado' : 'tickets rechazados eliminados'}.`);
        });
    };

    const clearOldReceipts = () => {
        if (!window.confirm(`¿Limpiar los recibos locales con más de ${RECEIPT_RETENTION_DAYS} días de antigüedad?`)) {
            return;
        }

        void runAction(async () => {
            const removed = await purgeOldReceipts();
            setNotice(`${removed} ${removed === 1 ? 'recibo antiguo eliminado' : 'recibos antiguos eliminados'}.`);
        });
    };

    const persistStorage = () => {
        void runAction(async () => {
            const persisted = await requestPersistentStorage();
            setNotice(
                persisted
                    ? 'El navegador guardará los datos del POS con almacenamiento persistente.'
                    : 'El navegador no concedió almacenamiento persistente; los datos siguen en IndexedDB y pueden limpiarse si falta espacio.',
            );
        });
    };

    const pendingTotal =
        data.pendingSales.length + data.pendingCash.length + data.pendingMovements.length + data.pendingReturns.length;
    const retrySeconds =
        syncStatus.retrying && syncStatus.nextRetryAt ? Math.max(0, Math.ceil((syncStatus.nextRetryAt - now) / 1000)) : null;

    return (
        <div className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/75 p-4 backdrop-blur-sm sm:items-center">
            <div
                className="w-full max-w-3xl rounded-2xl border border-neutral-800 bg-neutral-900 shadow-2xl"
                role="dialog"
                aria-modal="true"
                aria-label="Cola de sincronización"
            >
                <div className="flex items-center justify-between border-b border-neutral-800 px-5 py-4">
                    <div>
                        <p className="text-xs tracking-wide text-neutral-400 uppercase">POS offline</p>
                        <h2 className="text-lg font-semibold">Cola y sincronización</h2>
                    </div>
                    <button
                        type="button"
                        data-testid="pos-queue-close"
                        onClick={onClose}
                        disabled={busy}
                        className="rounded-lg p-2 text-neutral-400 hover:bg-neutral-800 hover:text-neutral-100 disabled:opacity-40"
                        aria-label="Cerrar"
                    >
                        <X className="size-5" />
                    </button>
                </div>

                <div className="max-h-[75vh] space-y-5 overflow-y-auto p-5">
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-neutral-800 bg-neutral-950/60 p-4">
                        <div className="text-sm">
                            {!online ? (
                                <p className="text-amber-300">Sin conexión. La cola se enviará automáticamente al reconectar.</p>
                            ) : retrySeconds !== null ? (
                                <p className="text-amber-300">
                                    Reintento automático en ~{retrySeconds}s (intento {syncStatus.retryAttempt ?? 1}).
                                </p>
                            ) : pendingTotal > 0 ? (
                                <p className="text-neutral-300">Hay {pendingTotal} operaciones pendientes de envío.</p>
                            ) : (
                                <p className="text-emerald-300">Todo sincronizado.</p>
                            )}
                            {syncStatus.status === 'error' && syncStatus.message && (
                                <p className="mt-1 text-xs text-red-300">{syncStatus.message}</p>
                            )}
                        </div>
                        <button
                            type="button"
                            data-testid="pos-queue-sync"
                            onClick={onSync}
                            disabled={!online || syncStatus.status === 'syncing' || busy}
                            className="inline-flex h-10 items-center gap-2 rounded-lg border border-neutral-700 px-3 text-sm font-medium text-neutral-200 hover:border-neutral-500 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <RefreshCw className={`size-4 ${syncStatus.status === 'syncing' ? 'animate-spin' : ''}`} />
                            {syncStatus.status === 'syncing' ? 'Sincronizando…' : 'Sincronizar ahora'}
                        </button>
                    </div>

                    {notice && <div className="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-300">{notice}</div>}

                    <section>
                        <h3 className="mb-2 text-sm font-semibold text-neutral-200">Pendientes de envío ({pendingTotal})</h3>
                        {loading ? (
                            <p className="text-sm text-neutral-500">Cargando cola local…</p>
                        ) : pendingTotal === 0 ? (
                            <p className="rounded-lg border border-dashed border-neutral-800 p-4 text-sm text-neutral-500">
                                No hay ventas, devoluciones, movimientos ni eventos de caja en cola.
                            </p>
                        ) : (
                            <div className="space-y-2">
                                {data.pendingSales.map((entry) => (
                                    <div
                                        key={entry.uuid}
                                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-neutral-800 bg-neutral-950/40 p-3 text-sm"
                                    >
                                        <div className="flex items-center gap-2">
                                            <Clock className="size-4 text-amber-300" />
                                            <span className="font-medium">Venta {entry.receipt.folio}</span>
                                        </div>
                                        <div className="flex items-center gap-3 text-xs text-neutral-400">
                                            <span>{formatDateTime(entry.created_at)}</span>
                                            <span className="font-medium text-neutral-200">
                                                {money(Number(entry.receipt.total) + Number(entry.receipt.tip_amount ?? 0))}
                                            </span>
                                        </div>
                                    </div>
                                ))}

                                {data.pendingReturns.map((entry) => (
                                    <div
                                        key={entry.uuid}
                                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-neutral-800 bg-neutral-950/40 p-3 text-sm"
                                    >
                                        <div className="flex items-center gap-2">
                                            <Clock className="size-4 text-amber-300" />
                                            <span className="font-medium">Devolución ({entry.payload.items.length} artículos)</span>
                                        </div>
                                        <span className="text-xs text-neutral-400">{formatDateTime(entry.created_at)}</span>
                                    </div>
                                ))}

                                {data.pendingCash.length > 0 && (
                                    <div className="rounded-lg border border-neutral-800 bg-neutral-950/40 p-3 text-sm text-neutral-300">
                                        {data.pendingCash.length} {data.pendingCash.length === 1 ? 'evento de caja pendiente' : 'eventos de caja pendientes'}
                                    </div>
                                )}

                                {data.pendingMovements.map((movement) => (
                                    <div
                                        key={movement.uuid}
                                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-neutral-800 bg-neutral-950/40 p-3 text-sm"
                                    >
                                        <div className="flex items-center gap-2">
                                            <Clock className="size-4 text-amber-300" />
                                            <span className="font-medium">
                                                {cashMovementTypeLabel(movement.type)} · {movement.reason}
                                            </span>
                                        </div>
                                        <div className="flex items-center gap-3 text-xs text-neutral-400">
                                            <span>{formatDateTime(movement.occurred_at)}</span>
                                            <span className="font-medium text-neutral-200">
                                                {money(cashMovementEffect(movement.type, movement.amount))}
                                            </span>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>

                    {data.rejectedMovements.length > 0 && (
                        <section>
                            <h3 className="mb-2 text-sm font-semibold text-neutral-200">
                                Movimientos de efectivo rechazados ({data.rejectedMovements.length})
                            </h3>
                            <div className="space-y-2">
                                {data.rejectedMovements.map((movement) => (
                                    <div key={movement.uuid} className="rounded-lg border border-red-500/30 bg-red-500/5 p-3 text-sm">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex items-center gap-2">
                                                <AlertTriangle className="size-4 text-red-300" />
                                                <span className="font-medium">
                                                    {cashMovementTypeLabel(movement.type)} · {movement.reason}
                                                </span>
                                            </div>
                                            <span className="text-xs text-neutral-400">{formatDateTime(movement.occurred_at)}</span>
                                        </div>
                                        <p className="mt-1 text-xs text-red-300">
                                            {movement.error ?? 'El servidor rechazó el movimiento de caja.'}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </section>
                    )}

                    <section>
                        <div className="mb-2 flex items-center justify-between gap-2">
                            <h3 className="text-sm font-semibold text-neutral-200">Ventas rechazadas ({data.rejected.length})</h3>
                            {data.rejected.length > 0 && (
                                <button
                                    type="button"
                                    onClick={clearRejected}
                                    disabled={busy}
                                    className="text-xs text-red-300 hover:underline disabled:opacity-50"
                                >
                                    Borrar todas
                                </button>
                            )}
                        </div>
                        {data.rejected.length === 0 ? (
                            <p className="rounded-lg border border-dashed border-neutral-800 p-4 text-sm text-neutral-500">No hay ventas rechazadas.</p>
                        ) : (
                            <div className="space-y-2">
                                {data.rejected.map((receipt) => (
                                    <div key={receipt.uuid} className="rounded-lg border border-red-500/30 bg-red-500/5 p-3 text-sm">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex items-center gap-2">
                                                <AlertTriangle className="size-4 text-red-300" />
                                                <span className="font-medium">{receipt.folio}</span>
                                                <span className="text-xs text-neutral-500">{formatDateTime(receipt.sold_at)}</span>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <span className="font-medium">{money(receipt.total)}</span>
                                                <button
                                                    type="button"
                                                    onClick={() => discardRejected(receipt)}
                                                    disabled={busy}
                                                    className="inline-flex items-center gap-1 rounded-lg border border-neutral-700 px-2 py-1 text-xs text-neutral-300 hover:border-red-500/50 hover:text-red-300 disabled:opacity-50"
                                                >
                                                    <Trash2 className="size-3.5" />
                                                    Descartar
                                                </button>
                                            </div>
                                        </div>
                                        {(receipt.rejection_errors ?? []).length > 0 && (
                                            <ul className="mt-2 list-inside list-disc text-xs text-red-300">
                                                {(receipt.rejection_errors ?? []).map((error, index) => (
                                                    <li key={index}>{error}</li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>

                    <section>
                        <h3 className="mb-2 text-sm font-semibold text-neutral-200">Ventas para revisar ({data.needsReview.length})</h3>
                        {data.needsReview.length === 0 ? (
                            <p className="rounded-lg border border-dashed border-neutral-800 p-4 text-sm text-neutral-500">
                                No hay ventas marcadas para revisión en esta terminal.
                            </p>
                        ) : (
                            <div className="space-y-2">
                                {data.needsReview.map((receipt) => (
                                    <div key={receipt.uuid} className="rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-sm">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="font-medium">{receipt.folio}</span>
                                            <span className="text-xs text-neutral-400">
                                                {formatDateTime(receipt.sold_at)} · {money(receipt.total)}
                                            </span>
                                        </div>
                                        {receipt.review_reasons.length > 0 && (
                                            <ul className="mt-2 list-inside list-disc text-xs text-amber-300">
                                                {receipt.review_reasons.map((reason, index) => (
                                                    <li key={index}>{describeReviewReason(reason)}</li>
                                                ))}
                                            </ul>
                                        )}
                                        <p className="mt-1 text-xs text-neutral-500">Puedes revisarla en el backoffice, en /app/sales.</p>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>

                    <section className="rounded-xl border border-neutral-800 bg-neutral-950/60 p-4 text-sm">
                        <h3 className="mb-2 font-semibold text-neutral-200">Almacenamiento local</h3>
                        <div className="grid gap-2 text-xs text-neutral-400 sm:grid-cols-2">
                            <p>
                                Persistencia: {data.storage.persisted === null ? 'no disponible' : data.storage.persisted ? 'sí' : 'no'}
                            </p>
                            <p>
                                Uso: {formatBytes(data.storage.usage)}
                                {data.storage.quota !== null ? ` de ${formatBytes(data.storage.quota)}` : ''}
                            </p>
                            <p>Recibos locales guardados: {data.acceptedCount + data.needsReview.length + data.rejected.length}</p>
                            <p>Retención automática: {RECEIPT_RETENTION_DAYS} días</p>
                        </div>
                        <div className="mt-3 flex flex-wrap gap-2">
                            <button
                                type="button"
                                data-testid="pos-queue-purge-old"
                                onClick={clearOldReceipts}
                                disabled={busy}
                                className="inline-flex h-9 items-center gap-2 rounded-lg border border-neutral-700 px-3 text-xs font-medium text-neutral-300 hover:border-neutral-500 disabled:opacity-50"
                            >
                                <Trash2 className="size-3.5" />
                                Limpiar recibos de más de {RECEIPT_RETENTION_DAYS} días
                            </button>
                            {data.storage.persisted !== true && (
                                <button
                                    type="button"
                                    data-testid="pos-storage-persist"
                                    onClick={persistStorage}
                                    disabled={busy}
                                    className="inline-flex h-9 items-center gap-2 rounded-lg border border-neutral-700 px-3 text-xs font-medium text-neutral-300 hover:border-neutral-500 disabled:opacity-50"
                                >
                                    Solicitar almacenamiento persistente
                                </button>
                            )}
                        </div>
                    </section>
                </div>
            </div>
        </div>
    );
}
