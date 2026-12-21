import { RefreshCw, UserRound } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';
import { verifyPosPin } from '../cashier';
import type { PosCashier, PosSyncStatus } from '../types';

interface CashierUnlockModalProps {
    loading: boolean;
    cashiers: PosCashier[];
    activeCashier: PosCashier | null;
    online: boolean;
    syncStatus: PosSyncStatus;
    onSync: () => void;
    onUnlock: (cashier: PosCashier) => Promise<void> | void;
}

export default function CashierUnlockModal({ loading, cashiers, activeCashier, online, syncStatus, onSync, onUnlock }: CashierUnlockModalProps) {
    const [selectedUuid, setSelectedUuid] = useState<string>(activeCashier?.uuid ?? '');
    const [changing, setChanging] = useState(false);
    const [pin, setPin] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [verifying, setVerifying] = useState(false);

    useEffect(() => {
        if (activeCashier && selectedUuid === '') {
            setSelectedUuid(activeCashier.uuid);
        }
    }, [activeCashier, selectedUuid]);

    const selected = cashiers.find((cashier) => cashier.uuid === selectedUuid) ?? null;
    const picking = changing || selected === null;

    const chooseCashier = (cashier: PosCashier) => {
        setSelectedUuid(cashier.uuid);
        setChanging(false);
        setPin('');
        setError(null);
    };

    const submit: FormEventHandler = async (event) => {
        event.preventDefault();

        if (!selected) {
            setError('Selecciona un cajero.');
            return;
        }

        if (!/^\d{4}$/.test(pin.trim())) {
            setError('Ingresa tu PIN de 4 dígitos.');
            return;
        }

        setVerifying(true);
        setError(null);

        try {
            const valid = await verifyPosPin(selected, pin.trim());

            if (!valid) {
                setError('PIN incorrecto. Inténtalo de nuevo.');
                setPin('');
                return;
            }

            await onUnlock(selected);
            setPin('');
        } catch {
            setError('No se pudo validar el PIN en esta terminal.');
        } finally {
            setVerifying(false);
        }
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-sm">
            <div
                className="w-full max-w-md rounded-2xl border border-neutral-800 bg-neutral-900 p-6 shadow-2xl"
                role="dialog"
                aria-modal="true"
                aria-label="Cajero de la terminal"
            >
                <p className="text-xs font-semibold tracking-[0.2em] text-emerald-400 uppercase">Punto de venta</p>
                <h2 className="mt-1 text-xl font-semibold">{picking ? 'Seleccionar cajero' : 'Desbloquear turno'}</h2>

                {loading ? (
                    <p className="mt-4 text-sm text-neutral-400">Cargando cajeros de la terminal…</p>
                ) : cashiers.length === 0 ? (
                    <div className="mt-4 space-y-3 text-sm text-neutral-400">
                        <p>
                            No hay cajeros con PIN POS disponibles. Configura un PIN de 4 dígitos en{' '}
                            <span className="font-medium text-neutral-200">/app/team</span> y sincroniza la terminal.
                        </p>
                        <button
                            type="button"
                            data-testid="pos-cashier-sync"
                            onClick={onSync}
                            disabled={!online || syncStatus.status === 'syncing'}
                            className="inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl border border-neutral-700 text-sm font-medium text-neutral-200 transition-colors hover:border-neutral-500 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <RefreshCw className={`size-4 ${syncStatus.status === 'syncing' ? 'animate-spin' : ''}`} />
                            {syncStatus.status === 'syncing' ? 'Sincronizando…' : 'Sincronizar catálogo y cajeros'}
                        </button>
                        {!online && (
                            <p className="text-xs text-amber-300">Sin conexión: necesitas sincronizar al menos una vez para descargar cajeros.</p>
                        )}
                    </div>
                ) : picking ? (
                    <div className="mt-4 space-y-2">
                        <p className="text-sm text-neutral-400">Elige quién va a operar esta terminal.</p>
                        <div className="max-h-72 space-y-2 overflow-y-auto">
                            {cashiers.map((cashier) => (
                                <button
                                    key={cashier.uuid}
                                    type="button"
                                    data-testid="pos-cashier-option"
                                    onClick={() => chooseCashier(cashier)}
                                    className="flex w-full items-center justify-between gap-3 rounded-xl border border-neutral-800 bg-neutral-950/60 px-4 py-3 text-left transition-colors hover:border-emerald-500/60"
                                >
                                    <span className="flex items-center gap-3">
                                        <span className="rounded-lg border border-neutral-700 p-2 text-emerald-300">
                                            <UserRound className="size-4" />
                                        </span>
                                        <span>
                                            <span className="block text-sm font-medium text-neutral-100">{cashier.name || 'Sin nombre'}</span>
                                            <span className="block text-xs text-neutral-500">{cashier.role_label}</span>
                                        </span>
                                    </span>
                                </button>
                            ))}
                        </div>
                        {activeCashier && (
                            <button
                                type="button"
                                onClick={() => {
                                    setSelectedUuid(activeCashier.uuid);
                                    setChanging(false);
                                    setPin('');
                                    setError(null);
                                }}
                                className="mt-2 w-full rounded-xl border border-neutral-800 px-4 py-2 text-xs text-neutral-400 hover:border-neutral-600 hover:text-neutral-200"
                            >
                                Volver a {activeCashier.name}
                            </button>
                        )}
                    </div>
                ) : (
                    <form onSubmit={submit} className="mt-4 space-y-4">
                        <div className="flex items-center gap-3 rounded-xl border border-neutral-800 bg-neutral-950/60 p-4">
                            <span className="rounded-lg border border-neutral-700 p-2 text-emerald-300">
                                <UserRound className="size-5" />
                            </span>
                            <div>
                                <p className="text-sm font-semibold text-neutral-100">{selected.name || 'Sin nombre'}</p>
                                <p className="text-xs text-neutral-500">{selected.role_label}</p>
                            </div>
                        </div>

                        {error && <div className="rounded-lg border border-red-500/40 bg-red-500/10 px-3 py-2 text-sm text-red-300">{error}</div>}

                        <label htmlFor="pos-cashier-pin" className="grid gap-2 text-sm font-medium text-neutral-300">
                            PIN de 4 dígitos
                            <input
                                id="pos-cashier-pin"
                                data-testid="pos-cashier-pin-input"
                                type="password"
                                inputMode="numeric"
                                autoComplete="off"
                                maxLength={4}
                                value={pin}
                                onChange={(event) => setPin(event.target.value.replace(/\D/g, '').slice(0, 4))}
                                disabled={verifying}
                                autoFocus
                                className="h-14 w-full rounded-xl border border-neutral-700 bg-neutral-950 px-4 text-center font-mono text-2xl tracking-[0.4em] text-neutral-100 focus:border-emerald-500 focus:outline-none disabled:opacity-50"
                            />
                        </label>

                        <button
                            type="submit"
                            data-testid="pos-cashier-unlock-submit"
                            disabled={verifying || pin.length !== 4}
                            className="h-12 w-full rounded-xl bg-emerald-500 font-semibold text-neutral-950 transition-colors hover:bg-emerald-400 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {verifying ? 'Validando PIN…' : activeCashier ? 'Desbloquear turno' : 'Iniciar turno'}
                        </button>

                        {activeCashier && (
                            <button
                                type="button"
                                data-testid="pos-cashier-change"
                                onClick={() => {
                                    setChanging(true);
                                    setPin('');
                                    setError(null);
                                }}
                                className="w-full text-center text-xs text-neutral-400 hover:text-neutral-200"
                            >
                                Cambiar cajero
                            </button>
                        )}
                    </form>
                )}
            </div>
        </div>
    );
}
