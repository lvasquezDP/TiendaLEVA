import { useCallback, useEffect, useRef, useState } from 'react';
import { PosApiError, fetchMe } from './api';
import { adoptServerCashSession } from './cash';
import PairingScreen from './components/PairingScreen';
import PosTerminal from './components/PosTerminal';
import { clearDeviceSession, getMeta, setMeta } from './db';
import { clearProductImageCache } from './images';
import { purgeOldReceipts, requestPersistentStorage } from './maintenance';
import { ensureNumberingRange, flushOutbox, getPendingQueueSummary, isUnauthorized } from './sales';
import { syncCatalog } from './sync';
import type { PosDeviceInfo, PosSyncStatus } from './types';

interface PosAppProps {
    tenantName: string;
    tenantSlug: string;
    currency: string;
    receiptFooter: string;
}

type SessionState = 'loading' | 'unpaired' | 'ready';

const RETRY_BASE_MS = 5_000;
const RETRY_MAX_MS = 60_000;

export default function PosApp({ tenantName, currency, receiptFooter }: PosAppProps) {
    const [session, setSession] = useState<SessionState>('loading');
    const [token, setToken] = useState<string | null>(null);
    const [device, setDevice] = useState<PosDeviceInfo | null>(null);
    const [online, setOnline] = useState<boolean>(() => (typeof navigator === 'undefined' ? true : navigator.onLine));
    const [bootstrapError, setBootstrapError] = useState<string | null>(null);
    const [syncStatus, setSyncStatus] = useState<PosSyncStatus>({ status: 'idle', lastSyncAt: null });
    const [refreshKey, setRefreshKey] = useState(0);
    const [queuedCount, setQueuedCount] = useState(0);
    const [updateAvailable, setUpdateAvailable] = useState(false);

    const syncingRef = useRef(false);
    const retryAttemptRef = useRef(0);

    const handleUnauthorized = useCallback(async (message?: string) => {
        retryAttemptRef.current = 0;
        await clearDeviceSession();
        await clearProductImageCache();
        setToken(null);
        setDevice(null);
        setBootstrapError(message ?? 'La terminal ya no está autorizada. Genera un código nuevo en /app/pos-devices y vuelve a emparejar.');
        setSyncStatus({ status: 'idle', lastSyncAt: null });
        setSession('unpaired');
    }, []);

    useEffect(() => {
        let cancelled = false;

        (async () => {
            const storedToken = await getMeta<string>('token');
            const storedDevice = await getMeta<PosDeviceInfo>('device');

            if (!storedToken || !storedDevice) {
                if (!cancelled) {
                    setSession('unpaired');
                }
                return;
            }

            const lastSyncAt = (await getMeta<string>('last_sync_at')) ?? null;

            try {
                const me = await fetchMe(storedToken);

                if (cancelled) {
                    return;
                }

                await setMeta('device', me.device);
                await setMeta('numbering', me.numbering);
                await setMeta('discounts', me.discounts);
                await adoptServerCashSession(me.cash_session);

                setToken(storedToken);
                setDevice(me.device);
                setSyncStatus({ status: 'idle', lastSyncAt });
                setSession('ready');
            } catch (error) {
                if (cancelled) {
                    return;
                }

                if (error instanceof PosApiError && error.status === 401) {
                    await handleUnauthorized();
                    return;
                }

                // Sin conexión: seguimos con la sesión y el catálogo local.
                setToken(storedToken);
                setDevice(storedDevice);
                setSyncStatus({ status: 'idle', lastSyncAt });
                setSession('ready');
            }
        })();

        return () => {
            cancelled = true;
        };
    }, [handleUnauthorized]);

    useEffect(() => {
        const handleOnline = () => setOnline(true);
        const handleOffline = () => setOnline(false);

        window.addEventListener('online', handleOnline);
        window.addEventListener('offline', handleOffline);

        return () => {
            window.removeEventListener('online', handleOnline);
            window.removeEventListener('offline', handleOffline);
        };
    }, []);

    useEffect(() => {
        const handleUpdateAvailable = () => setUpdateAvailable(true);

        window.addEventListener('pos-update-available', handleUpdateAvailable);

        return () => window.removeEventListener('pos-update-available', handleUpdateAvailable);
    }, []);

    useEffect(() => {
        if (session !== 'ready') {
            return;
        }

        void getPendingQueueSummary().then((summary) => setQueuedCount(summary.total));
        void requestPersistentStorage().catch(() => undefined);
        void purgeOldReceipts().catch(() => undefined);
    }, [session]);

    const runSync = useCallback(
        async (activeToken: string) => {
            if (syncingRef.current) {
                return;
            }

            syncingRef.current = true;
            setSyncStatus((previous) => ({
                ...previous,
                status: 'syncing',
                message: undefined,
                retrying: false,
                nextRetryAt: null,
            }));

            try {
                const summary = await syncCatalog(activeToken);
                await ensureNumberingRange(activeToken);

                let queuedSynced = 0;
                let cashProcessed = 0;
                let movementsProcessed = 0;
                let returnsProcessed = 0;
                let flushError: unknown = null;

                try {
                    const outcome = await flushOutbox(activeToken);
                    queuedSynced = outcome.synced.length;
                    cashProcessed = outcome.cashProcessed;
                    movementsProcessed = outcome.cashMovementsProcessed;
                    returnsProcessed = outcome.returnsSynced.length + outcome.returnsRejected.length;
                } catch (error) {
                    if (isUnauthorized(error)) {
                        throw error;
                    }
                    flushError = error;
                }

                if (flushError !== null) {
                    throw flushError;
                }

                const lastSyncAt = (await getMeta<string>('last_sync_at')) ?? summary.serverTime;
                const pending = await getPendingQueueSummary();
                setQueuedCount(pending.total);
                setRefreshKey((value) => value + 1);

                const parts = [summary.records === 1 ? '1 cambio aplicado' : `${summary.records} cambios aplicados`];

                if (queuedSynced > 0) {
                    parts.push(queuedSynced === 1 ? '1 venta enviada' : `${queuedSynced} ventas enviadas`);
                }

                if (cashProcessed > 0) {
                    parts.push(cashProcessed === 1 ? '1 evento de caja enviado' : `${cashProcessed} eventos de caja enviados`);
                }

                if (movementsProcessed > 0) {
                    parts.push(
                        movementsProcessed === 1 ? '1 movimiento de efectivo enviado' : `${movementsProcessed} movimientos de efectivo enviados`,
                    );
                }

                if (returnsProcessed > 0) {
                    parts.push(returnsProcessed === 1 ? '1 devolución enviada' : `${returnsProcessed} devoluciones enviadas`);
                }

                retryAttemptRef.current = 0;
                setSyncStatus({
                    status: 'idle',
                    lastSyncAt,
                    message: parts.join(' · '),
                    retrying: false,
                    nextRetryAt: null,
                    retryAttempt: 0,
                });
            } catch (error) {
                if (isUnauthorized(error)) {
                    await handleUnauthorized();
                    return;
                }

                const lastSyncAt = (await getMeta<string>('last_sync_at')) ?? null;
                const pending = await getPendingQueueSummary();
                setQueuedCount(pending.total);
                setRefreshKey((value) => value + 1);

                const attempt = retryAttemptRef.current + 1;
                retryAttemptRef.current = attempt;
                const delay = Math.min(RETRY_MAX_MS, RETRY_BASE_MS * 2 ** (attempt - 1));
                const nextRetryAt = Date.now() + delay;

                setSyncStatus({
                    status: 'error',
                    lastSyncAt,
                    message: error instanceof Error ? error.message : 'No se pudo sincronizar el catálogo.',
                    retrying: true,
                    nextRetryAt,
                    retryAttempt: attempt,
                });
            } finally {
                syncingRef.current = false;
            }
        },
        [handleUnauthorized],
    );

    useEffect(() => {
        if (session !== 'ready' || !token || !online) {
            return;
        }

        void runSync(token);
    }, [session, token, online, runSync]);

    useEffect(() => {
        if (session !== 'ready' || !token || !online || syncStatus.status === 'syncing') {
            return;
        }

        let target: number | null = null;

        if (syncStatus.retrying && syncStatus.nextRetryAt) {
            target = syncStatus.nextRetryAt;
        } else if (queuedCount > 0) {
            target = Date.now() + RETRY_BASE_MS;
        }

        if (target === null) {
            return;
        }

        const delay = Math.max(0, target - Date.now());
        const timer = window.setTimeout(() => {
            void runSync(token);
        }, delay);

        return () => window.clearTimeout(timer);
    }, [session, token, online, syncStatus.status, syncStatus.retrying, syncStatus.nextRetryAt, queuedCount, runSync]);

    const handleOutboxChanged = useCallback(async () => {
        const pending = await getPendingQueueSummary();
        setQueuedCount(pending.total);
        setRefreshKey((value) => value + 1);
    }, []);

    const handlePaired = (newToken: string, pairedDevice: PosDeviceInfo) => {
        retryAttemptRef.current = 0;
        setBootstrapError(null);
        setToken(newToken);
        setDevice(pairedDevice);
        setSyncStatus({ status: 'idle', lastSyncAt: null });
        setSession('ready');
    };

    const handleUnpair = async () => {
        retryAttemptRef.current = 0;
        await clearDeviceSession();
        await clearProductImageCache();
        setToken(null);
        setDevice(null);
        setBootstrapError(null);
        setSyncStatus({ status: 'idle', lastSyncAt: null });
        setSession('unpaired');
    };

    const applyUpdate = useCallback(() => {
        window.dispatchEvent(new Event('pos-apply-update'));
    }, []);

    if (session === 'loading') {
        return <div className="flex min-h-screen items-center justify-center bg-neutral-950 text-sm text-neutral-400">Cargando terminal POS…</div>;
    }

    if (session === 'unpaired' || !token || !device) {
        return <PairingScreen tenantName={tenantName} initialError={bootstrapError} onPaired={handlePaired} />;
    }

    return (
        <PosTerminal
            tenantName={tenantName}
            token={token}
            device={device}
            currency={currency}
            receiptFooter={receiptFooter}
            online={online}
            syncStatus={syncStatus}
            refreshKey={refreshKey}
            queuedCount={queuedCount}
            updateAvailable={updateAvailable}
            onApplyUpdate={applyUpdate}
            onSync={() => void runSync(token)}
            onUnpair={() => void handleUnpair()}
            onOutboxChanged={() => void handleOutboxChanged()}
            onUnauthorized={() => void handleUnauthorized()}
        />
    );
}
