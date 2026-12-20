import { useCallback, useEffect, useState } from 'react';
import { PosApiError, fetchMe } from './api';
import PairingScreen from './components/PairingScreen';
import PosHome, { type PosSyncStatus } from './components/PosHome';
import { clearDeviceSession, getMeta, setMeta } from './db';
import { syncCatalog } from './sync';
import type { PosDeviceInfo } from './types';

interface PosAppProps {
    tenantName: string;
    tenantSlug: string;
    currency: string;
}

type SessionState = 'loading' | 'unpaired' | 'ready';

export default function PosApp({ tenantName, currency }: PosAppProps) {
    const [session, setSession] = useState<SessionState>('loading');
    const [token, setToken] = useState<string | null>(null);
    const [device, setDevice] = useState<PosDeviceInfo | null>(null);
    const [online, setOnline] = useState<boolean>(() => (typeof navigator === 'undefined' ? true : navigator.onLine));
    const [bootstrapError, setBootstrapError] = useState<string | null>(null);
    const [syncStatus, setSyncStatus] = useState<PosSyncStatus>({ status: 'idle', lastSyncAt: null });
    const [refreshKey, setRefreshKey] = useState(0);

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

                setToken(storedToken);
                setDevice(me.device);
                setSyncStatus({ status: 'idle', lastSyncAt });
                setSession('ready');
            } catch (error) {
                if (cancelled) {
                    return;
                }

                if (error instanceof PosApiError && error.status === 401) {
                    await clearDeviceSession();
                    setBootstrapError('La terminal ya no está autorizada. Genera un código nuevo en /app/pos-devices y vuelve a emparejar.');
                    setSession('unpaired');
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
    }, []);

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

    const runSync = useCallback(async (activeToken: string) => {
        setSyncStatus((previous) => ({ ...previous, status: 'syncing', message: undefined }));

        try {
            const summary = await syncCatalog(activeToken);
            const lastSyncAt = (await getMeta<string>('last_sync_at')) ?? summary.serverTime;

            setRefreshKey((value) => value + 1);
            setSyncStatus({
                status: 'idle',
                lastSyncAt,
                message: summary.records === 1 ? '1 cambio aplicado' : `${summary.records} cambios aplicados`,
            });
        } catch (error) {
            if (error instanceof PosApiError && error.status === 401) {
                await clearDeviceSession();
                setToken(null);
                setDevice(null);
                setBootstrapError('La terminal ya no está autorizada. Genera un código nuevo en /app/pos-devices y vuelve a emparejar.');
                setSession('unpaired');
                return;
            }

            setSyncStatus((previous) => ({
                ...previous,
                status: 'error',
                message: error instanceof Error ? error.message : 'No se pudo sincronizar el catálogo.',
            }));
        }
    }, []);

    useEffect(() => {
        if (session !== 'ready' || !token || !online) {
            return;
        }

        void runSync(token);
    }, [session, token, online, runSync]);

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
        <PosHome
            tenantName={tenantName}
            device={device}
            currency={currency}
            online={online}
            syncStatus={syncStatus}
            refreshKey={refreshKey}
            onSync={() => void runSync(token)}
            onUnpair={() => void handleUnpair()}
        />
    );
}
