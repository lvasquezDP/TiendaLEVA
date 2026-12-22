import { useCallback, useEffect, useState } from 'react';
import { PosApiError, fetchMe } from './api';
import { adoptServerCashSession } from './cash';
import PairingScreen from './components/PairingScreen';
import PosSaleScreen from './components/PosSaleScreen';
import { clearDeviceSession, getMeta, setMeta } from './db';
import { countQueuedSales, flushOutbox, isUnauthorized } from './sales';
import { syncCatalog } from './sync';
import type { PosDeviceInfo, PosSyncStatus } from './types';

interface PosAppProps {
    tenantName: string;
    tenantSlug: string;
    currency: string;
    receiptFooter: string;
}

type SessionState = 'loading' | 'unpaired' | 'ready';

export default function PosApp({ tenantName, currency, receiptFooter }: PosAppProps) {
    const [session, setSession] = useState<SessionState>('loading');
    const [token, setToken] = useState<string | null>(null);
    const [device, setDevice] = useState<PosDeviceInfo | null>(null);
    const [online, setOnline] = useState<boolean>(() => (typeof navigator === 'undefined' ? true : navigator.onLine));
    const [bootstrapError, setBootstrapError] = useState<string | null>(null);
    const [syncStatus, setSyncStatus] = useState<PosSyncStatus>({ status: 'idle', lastSyncAt: null });
    const [refreshKey, setRefreshKey] = useState(0);
    const [queuedCount, setQueuedCount] = useState(0);

    const handleUnauthorized = useCallback(async (message?: string) => {
        await clearDeviceSession();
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
        if (session !== 'ready') {
            return;
        }

        void countQueuedSales().then(setQueuedCount);
    }, [session]);

    const runSync = useCallback(
        async (activeToken: string) => {
            setSyncStatus((previous) => ({ ...previous, status: 'syncing', message: undefined }));

            try {
                const summary = await syncCatalog(activeToken);
                let queuedSynced = 0;
                let cashProcessed = 0;
                let returnsProcessed = 0;

                try {
                    const outcome = await flushOutbox(activeToken);
                    queuedSynced = outcome.synced.length;
                    cashProcessed = outcome.cashProcessed;
                    returnsProcessed = outcome.returnsSynced.length + outcome.returnsRejected.length;
                } catch (flushError) {
                    if (isUnauthorized(flushError)) {
                        throw flushError;
                    }
                    // Error de red al vaciar el outbox: las ventas quedan en cola.
                }

                const lastSyncAt = (await getMeta<string>('last_sync_at')) ?? summary.serverTime;
                const remaining = await countQueuedSales();
                setQueuedCount(remaining);
                setRefreshKey((value) => value + 1);

                const parts = [summary.records === 1 ? '1 cambio aplicado' : `${summary.records} cambios aplicados`];

                if (queuedSynced > 0) {
                    parts.push(queuedSynced === 1 ? '1 venta enviada' : `${queuedSynced} ventas enviadas`);
                }

                if (cashProcessed > 0) {
                    parts.push(cashProcessed === 1 ? '1 evento de caja enviado' : `${cashProcessed} eventos de caja enviados`);
                }

                if (returnsProcessed > 0) {
                    parts.push(returnsProcessed === 1 ? '1 devolución enviada' : `${returnsProcessed} devoluciones enviadas`);
                }

                setSyncStatus({ status: 'idle', lastSyncAt, message: parts.join(' · ') });
            } catch (error) {
                if (isUnauthorized(error)) {
                    await handleUnauthorized();
                    return;
                }

                setSyncStatus((previous) => ({
                    ...previous,
                    status: 'error',
                    message: error instanceof Error ? error.message : 'No se pudo sincronizar el catálogo.',
                }));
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

    const handleOutboxChanged = useCallback(async () => {
        const count = await countQueuedSales();
        setQueuedCount(count);
        setRefreshKey((value) => value + 1);
    }, []);

    const handlePaired = (newToken: string, pairedDevice: PosDeviceInfo) => {
        setBootstrapError(null);
        setToken(newToken);
        setDevice(pairedDevice);
        setSyncStatus({ status: 'idle', lastSyncAt: null });
        setSession('ready');
    };

    const handleUnpair = async () => {
        await clearDeviceSession();
        setToken(null);
        setDevice(null);
        setBootstrapError(null);
        setSyncStatus({ status: 'idle', lastSyncAt: null });
        setSession('unpaired');
    };

    if (session === 'loading') {
        return <div className="flex min-h-screen items-center justify-center bg-neutral-950 text-sm text-neutral-400">Cargando terminal POS…</div>;
    }

    if (session === 'unpaired' || !token || !device) {
        return <PairingScreen tenantName={tenantName} initialError={bootstrapError} onPaired={handlePaired} />;
    }

    return (
        <PosSaleScreen
            tenantName={tenantName}
            token={token}
            device={device}
            currency={currency}
            receiptFooter={receiptFooter}
            online={online}
            syncStatus={syncStatus}
            refreshKey={refreshKey}
            queuedCount={queuedCount}
            onSync={() => void runSync(token)}
            onUnpair={() => void handleUnpair()}
            onOutboxChanged={() => void handleOutboxChanged()}
            onUnauthorized={() => void handleUnauthorized()}
        />
    );
}
