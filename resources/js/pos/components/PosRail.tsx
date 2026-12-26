import {
    ArrowDownUp,
    History,
    LayoutDashboard,
    LayoutGrid,
    List,
    Lock,
    Maximize2,
    Minimize2,
    RefreshCw,
    RotateCcw,
    ShoppingCart,
    Unplug,
    Wallet,
} from 'lucide-react';
import type { ReactNode } from 'react';

export type PosView = 'dashboard' | 'sell' | 'products' | 'sales';

interface PosRailProps {
    activeView: PosView;
    onNavigate: (view: PosView) => void;
    queuedCount: number;
    hasOpenCashSession: boolean;
    cashierUnlocked: boolean;
    hasActiveCashier: boolean;
    cashBusy: boolean;
    online: boolean;
    syncStatus: 'idle' | 'syncing' | 'error';
    fullscreenSupported: boolean;
    isFullscreen: boolean;
    onQueue: () => void;
    onCashMovement: () => void;
    onReturns: () => void;
    onCloseCash: () => void;
    onLock: () => void;
    onSync: () => void;
    onFullscreen: () => void;
    onUnpair: () => void;
}

interface RailButtonProps {
    label: string;
    testId: string;
    active?: boolean;
    disabled?: boolean;
    onClick: () => void;
    children: ReactNode;
    badge?: number;
}

function RailButton({ label, testId, active = false, disabled = false, onClick, children, badge }: RailButtonProps) {
    return (
        <button
            type="button"
            data-testid={testId}
            aria-label={label}
            title={label}
            disabled={disabled}
            onClick={onClick}
            className={`relative flex size-11 shrink-0 items-center justify-center rounded-xl transition-colors focus-visible:ring-2 focus-visible:ring-emerald-400 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-35 ${
                active ? 'bg-neutral-800 text-emerald-300 shadow-inner' : 'text-neutral-400 hover:bg-neutral-800/70 hover:text-neutral-100'
            }`}
        >
            {children}
            <span className="sr-only">{label}</span>
            {badge !== undefined && badge > 0 && (
                <span className="absolute -top-1 -right-1 min-w-5 rounded-full bg-amber-500 px-1 text-center text-[10px] leading-5 font-bold text-neutral-950">
                    {badge}
                </span>
            )}
        </button>
    );
}

export default function PosRail({
    activeView,
    onNavigate,
    queuedCount,
    hasOpenCashSession,
    cashierUnlocked,
    hasActiveCashier,
    cashBusy,
    online,
    syncStatus,
    fullscreenSupported,
    isFullscreen,
    onQueue,
    onCashMovement,
    onReturns,
    onCloseCash,
    onLock,
    onSync,
    onFullscreen,
    onUnpair,
}: PosRailProps) {
    const navItems: Array<{ view: PosView; label: string; testId: string; icon: ReactNode }> = [
        { view: 'dashboard', label: 'Panel', testId: 'pos-nav-dashboard', icon: <LayoutDashboard className="size-5" /> },
        { view: 'sell', label: 'Vender', testId: 'pos-nav-sell', icon: <ShoppingCart className="size-5" /> },
        { view: 'products', label: 'Productos', testId: 'pos-nav-products', icon: <LayoutGrid className="size-5" /> },
        { view: 'sales', label: 'Ventas', testId: 'pos-nav-sales', icon: <History className="size-5" /> },
    ];

    return (
        <aside
            aria-label="Navegación de la terminal"
            className="flex w-full shrink-0 flex-row items-center gap-1 overflow-x-auto border-t border-neutral-800 bg-neutral-900/95 px-2 py-1.5 md:h-full md:w-16 md:flex-col md:items-center md:overflow-visible md:border-t-0 md:border-l md:px-0 md:py-3"
        >
            <nav aria-label="Vistas de la terminal" className="flex flex-row items-center gap-1 md:flex-col">
                {navItems.map((item) => (
                    <RailButton
                        key={item.view}
                        label={item.label}
                        testId={item.testId}
                        active={activeView === item.view}
                        onClick={() => onNavigate(item.view)}
                    >
                        {item.icon}
                    </RailButton>
                ))}
            </nav>

            <div className="mx-1 h-8 w-px shrink-0 bg-neutral-800 md:mx-0 md:my-2 md:h-px md:w-10" />

            <div className="flex flex-row items-center gap-1 md:flex-1 md:flex-col md:justify-between">
                <div className="flex flex-row items-center gap-1 md:flex-col">
                    <RailButton label="Cola de sincronización" testId="pos-queue-open" onClick={onQueue} badge={queuedCount}>
                        <List className="size-5" />
                    </RailButton>
                    <RailButton
                        label="Movimiento de caja"
                        testId="pos-cash-movement-open"
                        onClick={onCashMovement}
                        disabled={!hasOpenCashSession || cashBusy || !cashierUnlocked || !hasActiveCashier}
                    >
                        <ArrowDownUp className="size-5" />
                    </RailButton>
                    <RailButton label="Devoluciones" testId="pos-returns-open" onClick={onReturns} disabled={!cashierUnlocked || !hasActiveCashier}>
                        <RotateCcw className="size-5" />
                    </RailButton>
                    {hasOpenCashSession && (
                        <RailButton label="Cerrar caja" testId="pos-cash-close-open" onClick={onCloseCash} disabled={cashBusy}>
                            <Wallet className="size-5" />
                        </RailButton>
                    )}
                    {cashierUnlocked && hasActiveCashier && (
                        <RailButton label="Bloquear turno" testId="pos-cashier-lock" onClick={onLock}>
                            <Lock className="size-5" />
                        </RailButton>
                    )}
                </div>

                <div className="flex flex-row items-center gap-1 md:flex-col">
                    <RailButton
                        label={syncStatus === 'syncing' ? 'Sincronizando' : 'Sincronizar terminal'}
                        testId="pos-nav-sync"
                        onClick={onSync}
                        disabled={!online || syncStatus === 'syncing'}
                    >
                        <RefreshCw className={`size-5 ${syncStatus === 'syncing' ? 'animate-spin' : ''}`} />
                    </RailButton>
                    {fullscreenSupported && (
                        <RailButton
                            label={isFullscreen ? 'Salir de pantalla completa' : 'Pantalla completa'}
                            testId="pos-fullscreen-toggle"
                            onClick={onFullscreen}
                        >
                            {isFullscreen ? <Minimize2 className="size-5" /> : <Maximize2 className="size-5" />}
                        </RailButton>
                    )}
                    <RailButton label="Desemparejar terminal" testId="pos-nav-unpair" onClick={onUnpair}>
                        <Unplug className="size-5" />
                    </RailButton>
                </div>
            </div>
        </aside>
    );
}
