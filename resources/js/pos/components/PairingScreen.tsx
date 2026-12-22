import { FormEventHandler, useState } from 'react';
import { PosApiError, pairTerminal } from '../api';
import { adoptServerCashSession } from '../cash';
import { setMeta } from '../db';
import type { PosDeviceInfo } from '../types';

interface PairingScreenProps {
    tenantName: string;
    initialError?: string | null;
    onPaired: (token: string, device: PosDeviceInfo) => void;
}

export default function PairingScreen({ tenantName, initialError, onPaired }: PairingScreenProps) {
    const [code, setCode] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState<string | null>(initialError ?? null);

    const submit: FormEventHandler = async (event) => {
        event.preventDefault();

        const normalized = code.trim().toUpperCase();

        if (normalized.length === 0) {
            setError('Escribe el código de emparejamiento.');
            return;
        }

        setSubmitting(true);
        setError(null);

        try {
            const result = await pairTerminal(normalized);

            await setMeta('token', result.token);
            await setMeta('device', result.device);
            await setMeta('numbering', result.numbering);
            await setMeta('discounts', result.discounts);
            await adoptServerCashSession(result.cash_session);

            onPaired(result.token, result.device);
        } catch (caught) {
            setError(caught instanceof PosApiError ? caught.message : 'No se pudo emparejar la terminal.');
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <div className="flex min-h-screen items-center justify-center bg-neutral-950 p-6 text-neutral-100">
            <div className="w-full max-w-md rounded-2xl border border-neutral-800 bg-neutral-900 p-8 shadow-xl">
                <p className="text-xs font-semibold tracking-[0.2em] text-emerald-400 uppercase">Punto de venta</p>
                <h1 className="mt-2 text-2xl font-semibold tracking-tight">{tenantName}</h1>
                <p className="mt-2 text-sm text-neutral-400">
                    Esta terminal aún no está emparejada. Pide al dueño de la tienda un código de emparejamiento desde
                    <span className="font-medium text-neutral-200"> /app/pos-devices</span>.
                </p>

                {error && <div className="mt-4 rounded-lg border border-red-500/40 bg-red-500/10 px-3 py-2 text-sm text-red-300">{error}</div>}

                <form onSubmit={submit} className="mt-6 grid gap-4">
                    <label htmlFor="pairing-code" className="text-sm font-medium text-neutral-300">
                        Código de emparejamiento
                    </label>
                    <input
                        id="pairing-code"
                        data-testid="pos-pairing-input"
                        value={code}
                        onChange={(event) => setCode(event.target.value.toUpperCase())}
                        disabled={submitting}
                        maxLength={8}
                        autoComplete="off"
                        autoCapitalize="characters"
                        autoFocus
                        placeholder="ABCD2345"
                        className="h-14 w-full rounded-xl border border-neutral-700 bg-neutral-950 px-4 text-center font-mono text-2xl tracking-[0.3em] uppercase placeholder:text-neutral-600 focus:border-emerald-500 focus:outline-none"
                    />
                    <button
                        type="submit"
                        data-testid="pos-pair-submit"
                        disabled={submitting || code.trim().length === 0}
                        className="h-12 rounded-xl bg-emerald-500 font-semibold text-neutral-950 transition-colors hover:bg-emerald-400 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {submitting ? 'Emparejando…' : 'Emparejar terminal'}
                    </button>
                </form>
            </div>
        </div>
    );
}
