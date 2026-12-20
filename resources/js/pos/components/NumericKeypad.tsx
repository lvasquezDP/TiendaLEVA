interface NumericKeypadProps {
    onKey: (key: string) => void;
    disabled?: boolean;
}

const digitKeys = ['7', '8', '9', '4', '5', '6', '1', '2', '3', 'C', '0', '.'];

export default function NumericKeypad({ onKey, disabled = false }: NumericKeypadProps) {
    const buttonClass =
        'h-12 rounded-xl border border-neutral-700 bg-neutral-800 text-lg font-semibold text-neutral-100 transition-colors hover:border-neutral-500 active:bg-neutral-700 disabled:cursor-not-allowed disabled:opacity-50';

    return (
        <div className="grid grid-cols-3 gap-2" aria-label="Teclado numérico">
            {digitKeys.map((key) => (
                <button
                    key={key}
                    type="button"
                    disabled={disabled}
                    onClick={() => onKey(key)}
                    className={buttonClass}
                    aria-label={key === 'C' ? 'Limpiar' : key}
                >
                    {key}
                </button>
            ))}
            <button type="button" disabled={disabled} onClick={() => onKey('⌫')} className={`${buttonClass} col-span-3`} aria-label="Borrar dígito">
                ⌫ Borrar
            </button>
        </div>
    );
}
