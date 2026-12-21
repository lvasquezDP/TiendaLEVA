import { FormEventHandler, useState } from 'react';

interface OpenCashSessionModalProps {
    error: string | null;
    busy: boolean;
    onSubmit: (openingAmount: string) => Promise<void> | void;
}

export default function OpenCashSessionModal({ error, busy, onSubmit }: OpenCashSessionModalProps) {
    const [openingAmount, setOpeningAmount] = useState('0');
    const [localError, setLocalError] = useState<string | null>(null);

    const submit: FormEventHandler = async (event) => {
        event.preventDefault();

        const parsed = Number(openingAmount.replace(',', '.'));

        if (openingAmount.trim() === '' || !Number.isFinite(parsed) || parsed < 0) {
            setLocalError('El fondo inicial debe ser un número mayor o igual a cero.');
            return;
        }

        setLocalError(null);
        await onSubmit(openingAmount.trim().replace(',', '.'));
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-sm">
            <div
                className="w-full max-w-md rounded-2xl border border-neutral-800 bg-neutral-900 p-6 shadow-2xl"
                role="dialog"
                aria-modal="true"
                aria-label="Abrir caja"
            >
                <p className="text-xs font-semibold tracking-[0.2em] text-emerald-400 uppercase">Sesión de caja</p>
                <h2 className="mt-1 text-xl font-semibold">Abrir caja</h2>
                <p className="mt-2 text-sm text-neutral-400">
                    Captura el fondo inicial de efectivo para comenzar a vender en esta terminal. La apertura se guarda sin conexión y se sincroniza
                    automáticamente.
                </p>

                {(localError || error) && (
                    <div className="mt-4 rounded-lg border border-red-500/40 bg-red-500/10 px-3 py-2 text-sm text-red-300">{localError ?? error}</div>
                )}

                <form onSubmit={submit} className="mt-5 grid gap-4">
                    <label htmlFor="pos-cash-opening" className="grid gap-2 text-sm font-medium text-neutral-300">
                        Fondo inicial
                        <input
                            id="pos-cash-opening"
                            data-testid="pos-cash-opening-input"
                            value={openingAmount}
                            onChange={(event) => setOpeningAmount(event.target.value)}
                            inputMode="decimal"
                            autoFocus
                            disabled={busy}
                            className="h-14 w-full rounded-xl border border-neutral-700 bg-neutral-950 px-4 text-right font-mono text-2xl text-neutral-100 focus:border-emerald-500 focus:outline-none disabled:opacity-50"
                        />
                    </label>

                    <button
                        type="submit"
                        data-testid="pos-cash-open-submit"
                        disabled={busy}
                        className="h-12 rounded-xl bg-emerald-500 font-semibold text-neutral-950 transition-colors hover:bg-emerald-400 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {busy ? 'Abriendo caja…' : 'Abrir caja y vender'}
                    </button>
                </form>
            </div>
        </div>
    );
}
