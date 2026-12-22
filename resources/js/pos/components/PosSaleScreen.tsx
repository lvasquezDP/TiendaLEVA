import { ArrowDownUp, List, Maximize2, Minimize2, PauseCircle, Percent, Plus, RefreshCw, RotateCcw, Search, Trash2, Unplug, UserRound, Wallet, X } from 'lucide-react';
import { KeyboardEvent, useEffect, useMemo, useRef, useState } from 'react';
import {
    clearClosedLocalCashSession,
    closeLocalCashSession,
    createLocalCashMovement,
    getCashSessionError,
    getLocalCashSession,
    openLocalCashSession,
} from '../cash';
import { getActiveCashier, getPosCashiers, setActiveCashier as persistActiveCashier } from '../cashier';
import { db, getMeta, setMeta } from '../db';
import { buildCartLine, calculateCart, formatDateTime, formatQuantity, quantityToApi, round3, type CartLine } from '../pricing';
import { buildReceipt, flushOutbox, isUnauthorized, queueSale, reserveNextFolio } from '../sales';
import type {
    PosCashier,
    PosCashMovementType,
    PosCashSessionLocal,
    PosDeviceInfo,
    PosDiscountsInfo,
    PosProduct,
    PosReceipt,
    PosSalePayload,
    PosSyncStatus,
    PosTax,
} from '../types';
import CashClosedSummaryModal from './CashClosedSummaryModal';
import CashierUnlockModal from './CashierUnlockModal';
import CashMovementModal from './CashMovementModal';
import CloseCashSessionModal from './CloseCashSessionModal';
import OpenCashSessionModal from './OpenCashSessionModal';
import PaymentModal, { type PaymentSubmission } from './PaymentModal';
import QueueModal from './QueueModal';
import ReceiptModal from './ReceiptModal';
import ReturnModal from './ReturnModal';

interface HeldSale {
    id: string;
    created_at: string;
    cart: CartLine[];
}

interface PosSaleScreenProps {
    tenantName: string;
    token: string;
    device: PosDeviceInfo;
    currency: string;
    receiptFooter: string;
    online: boolean;
    syncStatus: PosSyncStatus;
    refreshKey: number;
    queuedCount: number;
    updateAvailable: boolean;
    onApplyUpdate: () => void;
    onSync: () => void;
    onUnpair: () => void;
    onOutboxChanged: () => void;
    onUnauthorized: () => void;
}

export default function PosSaleScreen({
    tenantName,
    token,
    device,
    currency,
    receiptFooter,
    online,
    syncStatus,
    refreshKey,
    queuedCount,
    updateAvailable,
    onApplyUpdate,
    onSync,
    onUnpair,
    onOutboxChanged,
    onUnauthorized,
}: PosSaleScreenProps) {
    const [products, setProducts] = useState<PosProduct[]>([]);
    const [taxes, setTaxes] = useState<Record<string, PosTax>>({});
    const [stockByProduct, setStockByProduct] = useState<Record<string, string>>({});
    const [loading, setLoading] = useState(true);

    const [search, setSearch] = useState('');
    const searchInputRef = useRef<HTMLInputElement>(null);

    const [cart, setCart] = useState<CartLine[]>([]);
    const [heldSales, setHeldSales] = useState<HeldSale[]>([]);
    const [holdsOpen, setHoldsOpen] = useState(false);

    const [paymentOpen, setPaymentOpen] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [submitError, setSubmitError] = useState<string | null>(null);
    const [receipt, setReceipt] = useState<PosReceipt | null>(null);

    const [cashSession, setCashSession] = useState<PosCashSessionLocal | null>(null);
    const [cashLoaded, setCashLoaded] = useState(false);
    const [cashError, setCashError] = useState<string | null>(null);
    const [cashBusy, setCashBusy] = useState(false);
    const [closeCashOpen, setCloseCashOpen] = useState(false);
    const [cashMovementOpen, setCashMovementOpen] = useState(false);

    const [cashiers, setCashiers] = useState<PosCashier[]>([]);
    const [activeCashier, setActiveCashier] = useState<PosCashier | null>(null);
    const [cashiersLoaded, setCashiersLoaded] = useState(false);
    const [cashierUnlocked, setCashierUnlocked] = useState(false);
    const [returnsOpen, setReturnsOpen] = useState(false);
    const [queueOpen, setQueueOpen] = useState(false);
    const [discountsInfo, setDiscountsInfo] = useState<PosDiscountsInfo | null>(null);
    const [discountEditing, setDiscountEditing] = useState<string | null>(null);
    const [isFullscreen, setIsFullscreen] = useState(false);

    const activeCurrency = device.tenant.currency ?? currency ?? 'MXN';
    const money = useMemo(
        () => new Intl.NumberFormat('es', { style: 'currency', currency: activeCurrency, minimumFractionDigits: 2 }),
        [activeCurrency],
    );

    useEffect(() => {
        let cancelled = false;

        (async () => {
            setLoading(true);

            const allProducts = await db.products.orderBy('name').toArray();
            const taxRows = await db.taxes.toArray();
            const taxMap: Record<string, PosTax> = {};
            taxRows.forEach((tax) => {
                taxMap[tax.uuid] = tax;
            });

            const warehouseUuid = device.warehouse.uuid;
            const stocks = warehouseUuid ? await db.stocks.where('warehouse_uuid').equals(warehouseUuid).toArray() : [];
            const stockMap: Record<string, string> = {};
            stocks.forEach((stock) => {
                stockMap[stock.product_uuid] = stock.quantity;
            });

            if (!cancelled) {
                setProducts(allProducts);
                setTaxes(taxMap);
                setStockByProduct(stockMap);
                setLoading(false);
            }
        })();

        return () => {
            cancelled = true;
        };
    }, [device.warehouse.uuid, refreshKey]);

    useEffect(() => {
        void (async () => {
            const stored = (await getMeta<HeldSale[]>('held_sales')) ?? [];
            setHeldSales(stored);
        })();
    }, []);

    useEffect(() => {
        let cancelled = false;

        (async () => {
            const stored = await getMeta<PosDiscountsInfo>('discounts');

            if (!cancelled) {
                setDiscountsInfo(stored ?? null);
            }
        })();

        return () => {
            cancelled = true;
        };
    }, [refreshKey]);

    useEffect(() => {
        const handleFullscreenChange = () => setIsFullscreen(document.fullscreenElement !== null);

        document.addEventListener('fullscreenchange', handleFullscreenChange);

        return () => document.removeEventListener('fullscreenchange', handleFullscreenChange);
    }, []);

    useEffect(() => {
        let cancelled = false;

        (async () => {
            const local = await getLocalCashSession();
            const storedError = await getCashSessionError();

            if (!cancelled) {
                setCashSession(local);
                setCashError(storedError);
                setCashLoaded(true);
            }
        })();

        return () => {
            cancelled = true;
        };
    }, [refreshKey]);

    useEffect(() => {
        let cancelled = false;

        (async () => {
            const list = await getPosCashiers();
            const stored = await getActiveCashier();

            if (cancelled) {
                return;
            }

            setCashiers(list);
            setCashiersLoaded(true);
            setActiveCashier((current) => {
                const candidate = current ?? stored;

                if (!candidate) {
                    return null;
                }

                return list.find((cashier) => cashier.uuid === candidate.uuid) ?? null;
            });
        })();

        return () => {
            cancelled = true;
        };
    }, [refreshKey]);

    const persistHeld = async (next: HeldSale[]) => {
        setHeldSales(next);
        await setMeta('held_sales', next);
    };

    const filtered = useMemo(() => {
        const term = search.trim().toLowerCase();

        return products.filter((product) => {
            if (!product.is_active) {
                return false;
            }

            if (term === '') {
                return true;
            }

            return (
                product.name.toLowerCase().includes(term) ||
                product.sku.toLowerCase().includes(term) ||
                (product.barcode ?? '').toLowerCase().includes(term)
            );
        });
    }, [products, search]);

    const { lines: calculatedLines, totals } = useMemo(() => calculateCart(cart), [cart]);
    const discountLimitForCashier =
        activeCashier && ['owner', 'admin'].includes(activeCashier.role) ? 100 : Number(discountsInfo?.cashier_limit_percent ?? 0);
    const findDiscountError = (): string | null => {
        for (const line of calculatedLines) {
            if (line.discount_amount <= 0) {
                continue;
            }

            const configuredValue = Number(line.discount_value ?? 0);

            if (line.discount_type === 'percent' && configuredValue > 100) {
                return `El descuento de ${line.name} no puede superar 100%.`;
            }

            if (line.discount_type === 'amount' && configuredValue > line.gross_base + 0.0001) {
                return `El descuento de ${line.name} no puede superar el importe de la línea.`;
            }

            const effectivePercent = line.gross_base > 0 ? (line.discount_amount / line.gross_base) * 100 : 0;

            if (effectivePercent > discountLimitForCashier + 0.0001) {
                return `El descuento de ${line.name} supera el límite de ${discountLimitForCashier}%.`;
            }
        }

        return null;
    };
    const discountError = findDiscountError();

    const updateLineDiscount = (productUuid: string, patch: Partial<Pick<CartLine, 'discount_type' | 'discount_value' | 'discount_reason'>>) => {
        setCart((current) => current.map((line) => (line.product_uuid === productUuid ? { ...line, ...patch } : line)));
    };

    const addProduct = (product: PosProduct) => {
        if (!product.is_active) {
            return;
        }

        setCart((current) => {
            const existing = current.find((line) => line.product_uuid === product.uuid);

            if (existing) {
                return current.map((line) => (line.product_uuid === product.uuid ? { ...line, quantity: round3(line.quantity + 1) } : line));
            }

            return [...current, buildCartLine(product, product.tax_uuid ? taxes[product.tax_uuid] : undefined, 1)];
        });
    };

    const changeQuantity = (productUuid: string, delta: number) => {
        setCart((current) =>
            current
                .map((line) => (line.product_uuid === productUuid ? { ...line, quantity: round3(line.quantity + delta) } : line))
                .filter((line) => line.quantity > 0),
        );
    };

    const removeLine = (productUuid: string) => {
        setCart((current) => current.filter((line) => line.product_uuid !== productUuid));
    };

    const handleSearchKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key !== 'Enter') {
            return;
        }

        event.preventDefault();

        const term = search.trim().toLowerCase();

        if (term === '') {
            return;
        }

        const exact = products.find(
            (product) => product.is_active && ((product.barcode ?? '').toLowerCase() === term || product.sku.toLowerCase() === term),
        );
        const product = exact ?? (filtered.length === 1 ? filtered[0] : undefined);

        if (product) {
            addProduct(product);
            setSearch('');
        }
    };

    const holdCurrentSale = async () => {
        if (cart.length === 0) {
            return;
        }

        const hold: HeldSale = { id: crypto.randomUUID(), created_at: new Date().toISOString(), cart };
        await persistHeld([...heldSales, hold]);
        setCart([]);
    };

    const resumeHold = async (hold: HeldSale) => {
        if (cart.length > 0 && !window.confirm('¿Reemplazar el carrito actual con la venta en espera?')) {
            return;
        }

        setCart(hold.cart);
        await persistHeld(heldSales.filter((entry) => entry.id !== hold.id));
        setHoldsOpen(false);
    };

    const removeHold = async (holdId: string) => {
        await persistHeld(heldSales.filter((entry) => entry.id !== holdId));
    };

    const refreshCashSession = async () => {
        const local = await getLocalCashSession();
        setCashSession(local);
        setCashError(await getCashSessionError());
    };

    const handleUnlockCashier = async (cashier: PosCashier) => {
        await persistActiveCashier(cashier);
        setActiveCashier(cashier);
        setCashierUnlocked(true);
    };

    const handleOpenCash = async (openingAmount: string) => {
        if (!activeCashier || !cashierUnlocked) {
            return;
        }

        setCashBusy(true);

        try {
            const session = await openLocalCashSession(openingAmount, activeCashier.uuid, activeCashier.name);
            setCashSession(session);
            setCashError(null);

            try {
                const outcome = await flushOutbox(token);

                if (outcome.cashProcessed > 0 || outcome.cashRejected.length > 0) {
                    await refreshCashSession();
                }
            } catch (flushError) {
                if (isUnauthorized(flushError)) {
                    onUnauthorized();
                    return;
                }
                // Sin red: la apertura queda en cola y la caja opera localmente.
            }

            onOutboxChanged();
        } catch (error) {
            if (isUnauthorized(error)) {
                onUnauthorized();
                return;
            }

            setCashError(error instanceof Error ? error.message : 'No se pudo abrir la caja.');
        } finally {
            setCashBusy(false);
        }
    };

    const handleCloseCash = async (countedAmount: string, notes: string) => {
        if (!cashSession || cashSession.status !== 'open' || !activeCashier || !cashierUnlocked) {
            return;
        }

        setCashBusy(true);

        try {
            const closed = await closeLocalCashSession(cashSession, countedAmount, notes, activeCashier.uuid, activeCashier.name);
            setCashSession(closed);
            setCloseCashOpen(false);

            try {
                const outcome = await flushOutbox(token);

                if (outcome.cashProcessed > 0 || outcome.cashRejected.length > 0) {
                    await refreshCashSession();
                }
            } catch (flushError) {
                if (isUnauthorized(flushError)) {
                    onUnauthorized();
                    return;
                }
                // Sin red: el cierre queda en cola y se envía al reconectar.
            }

            onOutboxChanged();
        } finally {
            setCashBusy(false);
        }
    };

    const handleCashMovement = async (data: { type: PosCashMovementType; amount: string; reason: string }): Promise<void> => {
        if (!cashSession || cashSession.status !== 'open' || !activeCashier || !cashierUnlocked) {
            throw new Error('Abre una caja y desbloquea un cajero antes de registrar movimientos.');
        }

        setCashBusy(true);

        try {
            const movement = await createLocalCashMovement({
                sessionUuid: cashSession.uuid,
                type: data.type,
                amount: data.amount,
                reason: data.reason,
                cashierUuid: activeCashier.uuid,
                cashierName: activeCashier.name,
            });

            let outcome = null;

            try {
                outcome = await flushOutbox(token);
            } catch (flushError) {
                if (isUnauthorized(flushError)) {
                    onUnauthorized();
                    return;
                }
                // Sin red/servidor: el movimiento queda pendiente en la cola local.
            }

            if (outcome !== null) {
                const rejected = outcome.cashMovementsRejected.find((item) => item.uuid === movement.uuid);

                if (rejected) {
                    onOutboxChanged();
                    throw new Error(rejected.errors.join(' ') || 'El servidor rechazó el movimiento de caja.');
                }
            }

            onOutboxChanged();
            setCashMovementOpen(false);
        } finally {
            setCashBusy(false);
        }
    };

    const handleNewCashSession = async () => {
        await clearClosedLocalCashSession();
        setCashSession(null);
        setCashError(null);
    };

    const openPayment = () => {
        if (cart.length === 0 || cashSession?.status !== 'open' || !cashierUnlocked || !activeCashier || discountError !== null) {
            return;
        }

        setSubmitError(null);
        setPaymentOpen(true);
    };

    const cashierGateOpen = !cashiersLoaded || !cashierUnlocked || activeCashier === null;
    const cashGateOpen = !cashLoaded || cashSession === null || cashSession.status !== 'open';
    const anyModalOpen =
        paymentOpen ||
        receipt !== null ||
        holdsOpen ||
        queueOpen ||
        closeCashOpen ||
        cashMovementOpen ||
        returnsOpen ||
        cashGateOpen ||
        cashierGateOpen;
    const fullscreenSupported = typeof document !== 'undefined' && document.fullscreenEnabled;

    useEffect(() => {
        const handleKeyDown = (event: globalThis.KeyboardEvent) => {
            if (event.key === 'F2') {
                event.preventDefault();

                if (!anyModalOpen) {
                    searchInputRef.current?.focus();
                    searchInputRef.current?.select();
                }
                return;
            }

            if (event.key === 'F4') {
                event.preventDefault();

                if (
                    !anyModalOpen &&
                    cart.length > 0 &&
                    cashSession?.status === 'open' &&
                    cashierUnlocked &&
                    activeCashier &&
                    discountError === null
                ) {
                    setSubmitError(null);
                    setPaymentOpen(true);
                }
                return;
            }

            if (event.key === 'Escape') {
                if (receipt) {
                    setReceipt(null);
                } else if (paymentOpen && !submitting) {
                    setPaymentOpen(false);
                } else if (holdsOpen) {
                    setHoldsOpen(false);
                } else if (queueOpen) {
                    setQueueOpen(false);
                } else if (cashMovementOpen && !cashBusy) {
                    setCashMovementOpen(false);
                }
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [
        anyModalOpen,
        cart.length,
        cashSession,
        cashierUnlocked,
        activeCashier,
        discountError,
        receipt,
        paymentOpen,
        submitting,
        holdsOpen,
        queueOpen,
        closeCashOpen,
        cashMovementOpen,
        cashBusy,
    ]);

    const handlePaymentSubmit = async (submission: PaymentSubmission) => {
        if (cart.length === 0) {
            return;
        }

        if (!cashSession || cashSession.status !== 'open') {
            setSubmitError('Abre una sesión de caja antes de cobrar.');
            return;
        }

        if (!cashierUnlocked || !activeCashier) {
            setSubmitError('Desbloquea el turno del cajero antes de cobrar.');
            return;
        }

        const discountIssue = findDiscountError();

        if (discountIssue !== null) {
            setSubmitError(discountIssue);
            return;
        }

        setSubmitting(true);
        setSubmitError(null);

        try {
            const uuid = crypto.randomUUID();
            const soldAt = new Date().toISOString();
            const { series, number } = await reserveNextFolio(token);
            const { lines, totals: cartTotals } = calculateCart(cart);

            const payload: PosSalePayload = {
                uuid,
                series,
                number,
                sold_at: soldAt,
                cash_session_uuid: cashSession.uuid,
                cashier_uuid: activeCashier.uuid,
                tip_amount: submission.tipAmount,
                items: lines.map((line) => ({
                    product_uuid: line.product_uuid,
                    quantity: quantityToApi(line.quantity),
                    unit_price: Number(line.unit_price).toFixed(2),
                    discount_type: line.discount_amount > 0 ? (line.discount_type ?? 'percent') : null,
                    discount_value: line.discount_amount > 0 ? Number(line.discount_value ?? 0).toFixed(2) : '0.00',
                    discount_reason: line.discount_amount > 0 && (line.discount_reason ?? '').trim() !== '' ? line.discount_reason : null,
                    tax_rate: Number(line.tax_rate).toFixed(2),
                    tax_included: line.tax_included,
                })),
                payments: submission.payments,
                totals: {
                    subtotal: cartTotals.subtotal.toFixed(2),
                    tax_total: cartTotals.tax_total.toFixed(2),
                    total: cartTotals.total.toFixed(2),
                },
            };

            const receiptDraft = buildReceipt({
                uuid,
                series,
                number,
                soldAt,
                cashSessionUuid: cashSession.uuid,
                cashierUuid: activeCashier.uuid,
                cashierName: activeCashier.name,
                items: lines.map((line) => ({
                    product_uuid: line.product_uuid,
                    product_name: line.name,
                    sku: line.sku,
                    quantity: line.quantity,
                    unit_price: line.unit_price,
                    discount_type: line.discount_amount > 0 ? (line.discount_type ?? 'percent') : null,
                    discount_value: line.discount_amount > 0 ? Number(line.discount_value ?? 0).toFixed(2) : '0.00',
                    discount_amount: line.discount_amount.toFixed(2),
                    discount_reason: line.discount_amount > 0 && (line.discount_reason ?? '').trim() !== '' ? line.discount_reason : null,
                    tax_rate: line.tax_rate,
                    tax_included: line.tax_included,
                    line_subtotal: line.line_subtotal.toFixed(2),
                    line_tax: line.line_tax.toFixed(2),
                    line_total: line.line_total.toFixed(2),
                })),
                payments: submission.payments,
                totals: payload.totals,
                discountTotal: cartTotals.discount_total.toFixed(2),
                tipAmount: submission.tipAmount,
                cashReceived: submission.cashReceived,
                change: submission.change,
                device,
                tenantName,
                receiptFooter,
            });

            await queueSale(payload, receiptDraft);

            try {
                const outcome = await flushOutbox(token);
                const synced = outcome.synced.find((item) => item.uuid === uuid);

                if (synced) {
                    setReceipt(synced);
                    setCart([]);
                    setPaymentOpen(false);
                    onOutboxChanged();
                    return;
                }

                const rejected = outcome.rejected.find((item) => item.uuid === uuid);

                if (rejected) {
                    setSubmitError(rejected.errors.join(' ') || 'La venta fue rechazada por el servidor.');
                    onOutboxChanged();
                    return;
                }

                // Otro vaciado pudo procesar esta venta mientras esperábamos
                // turno; revisar el estado local antes de reportar falta de respuesta.
                const stored = await db.receipts.get(uuid);

                if (stored && (stored.status === 'accepted' || stored.status === 'needs_review')) {
                    setReceipt(stored);
                    setCart([]);
                    setPaymentOpen(false);
                    onOutboxChanged();
                    return;
                }

                if (stored?.status === 'rejected') {
                    setSubmitError((stored.rejection_errors ?? []).join(' ') || 'La venta fue rechazada por el servidor.');
                    onOutboxChanged();
                    return;
                }

                if (await db.outbox.get(uuid)) {
                    setReceipt({ ...receiptDraft, status: 'queued' });
                    setCart([]);
                    setPaymentOpen(false);
                    onOutboxChanged();
                    return;
                }

                setSubmitError('No se recibió respuesta para la venta. Revisa las ventas en cola.');
                onOutboxChanged();
            } catch (flushError) {
                if (isUnauthorized(flushError)) {
                    onUnauthorized();
                    return;
                }

                // La venta ya quedó guardada en el outbox local: mostrarla como
                // pendiente aunque el servidor no haya respondido (red o 5xx).
                setReceipt({ ...receiptDraft, status: 'queued' });
                setCart([]);
                setPaymentOpen(false);
                onOutboxChanged();
                return;
            }
        } catch (error) {
            if (isUnauthorized(error)) {
                onUnauthorized();
                return;
            }

            setSubmitError(error instanceof Error ? error.message : 'No se pudo registrar la venta.');
            onOutboxChanged();
        } finally {
            setSubmitting(false);
        }
    };

    const unpair = () => {
        if (window.confirm('¿Desemparejar esta terminal en este navegador? Tendrás que capturar un código nuevo.')) {
            onUnpair();
        }
    };

    const toggleFullscreen = async () => {
        try {
            if (document.fullscreenElement) {
                await document.exitFullscreen();
            } else {
                await document.documentElement.requestFullscreen();
            }
        } catch {
            // El navegador puede bloquear pantalla completa; el POS sigue operativo.
        }
    };

    return (
        <div className="flex h-screen flex-col overflow-hidden bg-neutral-950 text-neutral-100">
            <header className="shrink-0 border-b border-neutral-800 bg-neutral-900/80 px-4 py-3 backdrop-blur sm:px-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p className="text-[10px] font-semibold tracking-[0.2em] text-emerald-400 uppercase">Punto de venta</p>
                        <h1 className="text-lg font-semibold tracking-tight">
                            {tenantName} · {device.name}
                        </h1>
                        <p className="text-xs text-neutral-400">
                            {device.branch.name ?? 'Sucursal'} · {device.warehouse.name ?? 'Almacén'}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 text-xs">
                        {cashierUnlocked && activeCashier && (
                            <>
                                <span
                                    data-testid="pos-cashier-status"
                                    className="inline-flex items-center gap-1.5 rounded-full bg-indigo-500/15 px-2.5 py-1 font-medium text-indigo-300"
                                >
                                    <UserRound className="size-3.5" />
                                    {activeCashier.name || 'Cajero'}
                                </span>
                                <button
                                    type="button"
                                    data-testid="pos-cashier-lock"
                                    onClick={() => setCashierUnlocked(false)}
                                    className="inline-flex h-9 items-center rounded-lg border border-neutral-700 px-3 font-medium text-neutral-300 transition-colors hover:border-neutral-500"
                                >
                                    Bloquear turno
                                </button>
                            </>
                        )}

                        <span
                            className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 font-medium ${
                                online ? 'bg-emerald-500/15 text-emerald-300' : 'bg-amber-500/15 text-amber-300'
                            }`}
                        >
                            <span className={`size-1.5 rounded-full ${online ? 'bg-emerald-400' : 'bg-amber-400'}`} />
                            {online ? 'En línea' : 'Sin conexión'}
                        </span>

                        <button
                            type="button"
                            data-testid="pos-queue-open"
                            onClick={() => setQueueOpen(true)}
                            className={`inline-flex h-9 items-center gap-2 rounded-lg border px-3 font-medium transition-colors ${
                                queuedCount > 0
                                    ? 'border-amber-500/40 bg-amber-500/10 text-amber-300 hover:border-amber-400'
                                    : 'border-neutral-700 text-neutral-200 hover:border-neutral-500'
                            }`}
                        >
                            <List className="size-3.5" />
                            Cola
                            {queuedCount > 0 && (
                                <span className="rounded-full bg-amber-500/20 px-1.5 py-0.5 text-[10px] font-semibold text-amber-200">
                                    {queuedCount}
                                </span>
                            )}
                        </button>

                        {cashSession?.status === 'open' && (
                            <>
                                <span
                                    data-testid="pos-cash-status"
                                    className="inline-flex items-center gap-1.5 rounded-full bg-sky-500/15 px-2.5 py-1 font-medium text-sky-300"
                                >
                                    Caja abierta · {money.format(Number(cashSession.opening_amount))}
                                    {cashSession.sync_status === 'pending' ? ' · pendiente' : ''}
                                </span>
                                <button
                                    type="button"
                                    data-testid="pos-cash-movement-open"
                                    onClick={() => setCashMovementOpen(true)}
                                    disabled={cashBusy || !cashierUnlocked || !activeCashier}
                                    className="inline-flex h-9 items-center gap-2 rounded-lg border border-neutral-700 px-3 font-medium text-neutral-200 transition-colors hover:border-neutral-500 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    <ArrowDownUp className="size-3.5" />
                                    Movimiento
                                </button>
                                <button
                                    type="button"
                                    data-testid="pos-returns-open"
                                    onClick={() => setReturnsOpen(true)}
                                    disabled={!cashierUnlocked || !activeCashier}
                                    className="inline-flex h-9 items-center gap-2 rounded-lg border border-neutral-700 px-3 font-medium text-neutral-200 transition-colors hover:border-neutral-500 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    <RotateCcw className="size-3.5" />
                                    Devoluciones
                                </button>
                                <button
                                    type="button"
                                    data-testid="pos-cash-close-open"
                                    onClick={() => setCloseCashOpen(true)}
                                    disabled={cashBusy || closeCashOpen}
                                    className="inline-flex h-9 items-center gap-2 rounded-lg border border-neutral-700 px-3 font-medium text-neutral-200 transition-colors hover:border-neutral-500 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    <Wallet className="size-3.5" />
                                    Cerrar caja
                                </button>
                            </>
                        )}

                        <button
                            type="button"
                            onClick={onSync}
                            disabled={!online || syncStatus.status === 'syncing'}
                            className="inline-flex h-9 items-center gap-2 rounded-lg border border-neutral-700 px-3 font-medium text-neutral-200 transition-colors hover:border-neutral-500 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <RefreshCw className={`size-3.5 ${syncStatus.status === 'syncing' ? 'animate-spin' : ''}`} />
                            {syncStatus.status === 'syncing' ? 'Sincronizando…' : 'Sincronizar'}
                        </button>

                        {fullscreenSupported && (
                            <button
                                type="button"
                                data-testid="pos-fullscreen-toggle"
                                onClick={() => void toggleFullscreen()}
                                title={isFullscreen ? 'Salir de pantalla completa' : 'Modo kiosco: pantalla completa'}
                                className="inline-flex h-9 items-center gap-2 rounded-lg border border-neutral-700 px-3 font-medium text-neutral-200 transition-colors hover:border-neutral-500"
                            >
                                {isFullscreen ? <Minimize2 className="size-3.5" /> : <Maximize2 className="size-3.5" />}
                                {isFullscreen ? 'Salir' : 'Pantalla completa'}
                            </button>
                        )}

                        <button
                            type="button"
                            onClick={unpair}
                            className="inline-flex h-9 items-center gap-2 rounded-lg border border-neutral-800 px-3 font-medium text-neutral-400 transition-colors hover:border-red-500/50 hover:text-red-300"
                        >
                            <Unplug className="size-3.5" />
                            Desemparejar
                        </button>
                    </div>
                </div>

                {updateAvailable && (
                    <div
                        data-testid="pos-update-banner"
                        className="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-sky-500/40 bg-sky-500/10 px-3 py-2 text-xs text-sky-200"
                    >
                        <span>Hay una nueva versión del POS disponible. Se aplicará al recargar la terminal.</span>
                        <button
                            type="button"
                            data-testid="pos-update-apply"
                            onClick={onApplyUpdate}
                            disabled={submitting || cashBusy}
                            className="inline-flex h-8 items-center rounded-lg bg-sky-500 px-3 font-semibold text-neutral-950 transition-colors hover:bg-sky-400 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            Actualizar ahora
                        </button>
                    </div>
                )}

                <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-neutral-500">
                    <span>Última sincronización: {formatDateTime(syncStatus.lastSyncAt)}</span>
                    {syncStatus.status === 'error' && syncStatus.message && <span className="text-red-400">{syncStatus.message}</span>}
                    {syncStatus.status === 'idle' && syncStatus.message && <span className="text-emerald-400">{syncStatus.message}</span>}
                    {syncStatus.retrying && (
                        <span data-testid="pos-sync-retry" className="text-amber-300">
                            Reintento automático programado (intento {syncStatus.retryAttempt ?? 1}).
                        </span>
                    )}
                </div>
            </header>

            <main className="flex min-h-0 flex-1 flex-col lg:flex-row">
                <section className="flex min-h-0 flex-1 flex-col overflow-hidden p-4">
                    <div className="flex shrink-0 flex-wrap items-center gap-3">
                        <div className="relative min-w-0 flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-neutral-500" />
                            <input
                                ref={searchInputRef}
                                type="search"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                onKeyDown={handleSearchKeyDown}
                                placeholder="Buscar o escanear código (F2)"
                                className="h-12 w-full rounded-xl border border-neutral-800 bg-neutral-900 pr-4 pl-10 text-base text-neutral-100 placeholder:text-neutral-500 focus:border-emerald-500 focus:outline-none"
                            />
                        </div>
                        <p className="text-xs text-neutral-500">
                            {filtered.length} de {products.length} productos
                        </p>
                    </div>

                    <div className="mt-4 min-h-0 flex-1 overflow-y-auto pr-1">
                        {loading ? (
                            <p className="mt-10 text-center text-sm text-neutral-500">Cargando catálogo local…</p>
                        ) : filtered.length === 0 ? (
                            <div className="mt-10 rounded-2xl border border-dashed border-neutral-800 p-10 text-center text-sm text-neutral-400">
                                {products.length === 0
                                    ? 'El catálogo local está vacío. Conéctate y pulsa Sincronizar para descargarlo.'
                                    : 'No hay productos que coincidan con la búsqueda.'}
                            </div>
                        ) : (
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                                {filtered.map((product) => {
                                    const quantity = stockByProduct[product.uuid];

                                    return (
                                        <button
                                            key={product.uuid}
                                            type="button"
                                            data-testid={`pos-product-${product.sku}`}
                                            onClick={() => addProduct(product)}
                                            className="flex flex-col justify-between rounded-xl border border-neutral-800 bg-neutral-900 p-4 text-left transition-colors hover:border-emerald-500/70 focus:border-emerald-500 focus:outline-none"
                                        >
                                            <div>
                                                <h2 className="line-clamp-2 font-medium text-neutral-100">{product.name}</h2>
                                                <p className="mt-1 font-mono text-xs text-neutral-500">
                                                    {product.sku}
                                                    {product.barcode ? ` · ${product.barcode}` : ''}
                                                </p>
                                            </div>
                                            <div className="mt-4 flex items-end justify-between gap-2">
                                                <p className="text-lg font-semibold text-emerald-300">{money.format(Number(product.price))}</p>
                                                <span
                                                    className={`rounded-full px-2 py-0.5 text-xs font-medium ${
                                                        !product.track_stock
                                                            ? 'bg-neutral-800 text-neutral-400'
                                                            : Number(quantity ?? 0) > 0
                                                              ? 'bg-emerald-500/15 text-emerald-300'
                                                              : 'bg-amber-500/15 text-amber-300'
                                                    }`}
                                                >
                                                    {product.track_stock
                                                        ? `Stock ${quantity === undefined ? '0' : formatQuantity(Number(quantity))}`
                                                        : 'Sin stock'}
                                                </span>
                                            </div>
                                        </button>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                </section>

                <aside className="flex max-h-[55vh] w-full shrink-0 flex-col border-t border-neutral-800 bg-neutral-900 lg:max-h-none lg:w-[380px] lg:border-t-0 lg:border-l">
                    <div className="flex items-center justify-between border-b border-neutral-800 px-4 py-3">
                        <div>
                            <h2 className="font-semibold">Carrito</h2>
                            <p className="text-xs text-neutral-400">
                                {cart.length === 0 ? 'Sin artículos' : `${cart.length} ${cart.length === 1 ? 'artículo' : 'artículos'}`}
                            </p>
                        </div>
                        <div className="flex items-center gap-1.5">
                            {heldSales.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => setHoldsOpen(true)}
                                    className="rounded-lg border border-neutral-700 px-2.5 py-1.5 text-xs font-medium text-neutral-300 hover:border-neutral-500"
                                >
                                    En espera ({heldSales.length})
                                </button>
                            )}
                            <button
                                type="button"
                                onClick={() => void holdCurrentSale()}
                                disabled={cart.length === 0}
                                title="Poner venta en espera"
                                className="rounded-lg border border-neutral-700 p-2 text-neutral-300 hover:border-neutral-500 disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                <PauseCircle className="size-4" />
                                <span className="sr-only">Poner en espera</span>
                            </button>
                        </div>
                    </div>

                    <div className="min-h-0 flex-1 overflow-y-auto p-3">
                        {cart.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-neutral-800 p-6 text-center text-sm text-neutral-500">
                                Toca un producto o escanea su código para agregarlo.
                            </div>
                        ) : (
                            <ul className="space-y-2">
                                {calculatedLines.map((line) => (
                                    <li key={line.product_uuid} className="rounded-xl border border-neutral-800 bg-neutral-950/60 p-3">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium">{line.name}</p>
                                                <p className="font-mono text-[11px] text-neutral-500">{line.sku}</p>
                                            </div>
                                            <div className="shrink-0 text-right">
                                                {line.discount_amount > 0 && (
                                                    <p className="text-[11px] text-neutral-500 line-through">{money.format(line.gross_base)}</p>
                                                )}
                                                <p className="text-sm font-semibold">{money.format(line.line_total)}</p>
                                            </div>
                                        </div>
                                        <div className="mt-2 flex items-center justify-between gap-2">
                                            <div className="flex items-center gap-1">
                                                <button
                                                    type="button"
                                                    onClick={() => changeQuantity(line.product_uuid, -1)}
                                                    className="size-8 rounded-lg border border-neutral-700 text-lg leading-none hover:border-neutral-500"
                                                    aria-label="Quitar uno"
                                                >
                                                    −
                                                </button>
                                                <span className="min-w-10 text-center text-sm font-medium">{formatQuantity(line.quantity)}</span>
                                                <button
                                                    type="button"
                                                    onClick={() => changeQuantity(line.product_uuid, 1)}
                                                    className="flex size-8 items-center justify-center rounded-lg border border-neutral-700 hover:border-neutral-500"
                                                    aria-label="Agregar uno"
                                                >
                                                    <Plus className="size-4" />
                                                </button>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <span className="text-xs text-neutral-500">{money.format(Number(line.unit_price))} c/u</span>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setDiscountEditing(discountEditing === line.product_uuid ? null : line.product_uuid)
                                                    }
                                                    className={`rounded-lg p-1.5 transition-colors ${
                                                        line.discount_amount > 0
                                                            ? 'bg-amber-500/15 text-amber-300'
                                                            : 'text-neutral-500 hover:bg-neutral-800 hover:text-neutral-200'
                                                    }`}
                                                    aria-label="Descuento de línea"
                                                >
                                                    <Percent className="size-4" />
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => removeLine(line.product_uuid)}
                                                    className="rounded-lg p-1.5 text-neutral-500 hover:bg-neutral-800 hover:text-red-300"
                                                    aria-label="Eliminar línea"
                                                >
                                                    <Trash2 className="size-4" />
                                                </button>
                                            </div>
                                        </div>
                                        {line.discount_amount > 0 && discountEditing !== line.product_uuid && (
                                            <p className="mt-1 text-[11px] text-amber-300">
                                                Descuento -{money.format(line.discount_amount)}
                                                {line.discount_reason ? ` · ${line.discount_reason}` : ''}
                                            </p>
                                        )}
                                        {discountEditing === line.product_uuid && (
                                            <div className="mt-2 space-y-2 rounded-lg border border-neutral-800 bg-neutral-900/60 p-2 text-xs">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <select
                                                        value={line.discount_type ?? 'percent'}
                                                        onChange={(event) =>
                                                            updateLineDiscount(line.product_uuid, {
                                                                discount_type: event.target.value as 'percent' | 'amount',
                                                            })
                                                        }
                                                        aria-label="Tipo de descuento"
                                                        className="h-8 rounded-lg border border-neutral-700 bg-neutral-950 px-2 text-xs text-neutral-100 focus:border-emerald-500 focus:outline-none"
                                                    >
                                                        <option value="percent">%</option>
                                                        <option value="amount">$</option>
                                                    </select>
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        max={line.discount_type === 'percent' ? 100 : undefined}
                                                        step="0.01"
                                                        value={line.discount_value ?? '0'}
                                                        onChange={(event) =>
                                                            updateLineDiscount(line.product_uuid, { discount_value: event.target.value })
                                                        }
                                                        data-testid={`pos-line-discount-${line.product_uuid}`}
                                                        className="h-8 w-20 rounded-lg border border-neutral-700 bg-neutral-950 px-2 text-right text-xs text-neutral-100 focus:border-emerald-500 focus:outline-none"
                                                    />
                                                    <input
                                                        type="text"
                                                        maxLength={120}
                                                        value={line.discount_reason ?? ''}
                                                        onChange={(event) =>
                                                            updateLineDiscount(line.product_uuid, { discount_reason: event.target.value })
                                                        }
                                                        placeholder="Motivo (opcional)"
                                                        className="h-8 min-w-0 flex-1 rounded-lg border border-neutral-700 bg-neutral-950 px-2 text-xs text-neutral-100 focus:border-emerald-500 focus:outline-none"
                                                    />
                                                    <button
                                                        type="button"
                                                        onClick={() => setDiscountEditing(null)}
                                                        className="h-8 rounded-lg border border-neutral-700 px-2 text-xs text-neutral-300 hover:border-neutral-500"
                                                    >
                                                        Listo
                                                    </button>
                                                </div>
                                                <div className="flex items-center justify-between text-[11px] text-neutral-500">
                                                    <span>
                                                        {activeCashier && ['owner', 'admin'].includes(activeCashier.role)
                                                            ? 'Sin límite de descuento'
                                                            : `Límite de descuento: ${discountLimitForCashier}%`}
                                                    </span>
                                                    {line.discount_amount > 0 && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                updateLineDiscount(line.product_uuid, {
                                                                    discount_type: 'percent',
                                                                    discount_value: '0',
                                                                    discount_reason: '',
                                                                })
                                                            }
                                                            className="text-red-300 hover:underline"
                                                        >
                                                            Quitar descuento
                                                        </button>
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    <div className="shrink-0 space-y-2 border-t border-neutral-800 p-4 text-sm">
                        <div className="flex justify-between text-neutral-400">
                            <span>Subtotal</span>
                            <span>{money.format(totals.subtotal)}</span>
                        </div>
                        {totals.discount_total > 0 && (
                            <div className="flex justify-between text-amber-300">
                                <span>Descuento</span>
                                <span>-{money.format(totals.discount_total)}</span>
                            </div>
                        )}
                        <div className="flex justify-between text-neutral-400">
                            <span>Impuestos</span>
                            <span>{money.format(totals.tax_total)}</span>
                        </div>
                        <div className="flex justify-between border-t border-neutral-800 pt-2 text-lg font-semibold">
                            <span>Total</span>
                            <span>{money.format(totals.total)}</span>
                        </div>
                        {discountError && (
                            <p
                                data-testid="pos-discount-error"
                                className="rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-xs text-red-300"
                            >
                                {discountError}
                            </p>
                        )}
                        <button
                            type="button"
                            data-testid="pos-pay-open"
                            onClick={openPayment}
                            disabled={
                                cart.length === 0 || cashSession?.status !== 'open' || !cashierUnlocked || !activeCashier || discountError !== null
                            }
                            className="mt-2 h-12 w-full rounded-xl bg-emerald-500 text-base font-semibold text-neutral-950 transition-colors hover:bg-emerald-400 disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            Cobrar (F4)
                        </button>
                        <p className="text-center text-[11px] text-neutral-500">F2 buscar · F4 cobrar</p>
                    </div>
                </aside>
            </main>

            {paymentOpen && (
                <PaymentModal
                    total={totals.total}
                    currency={activeCurrency}
                    submitting={submitting}
                    error={submitError}
                    onSubmit={(submission) => void handlePaymentSubmit(submission)}
                    onClose={() => {
                        if (!submitting) {
                            setPaymentOpen(false);
                            setSubmitError(null);
                        }
                    }}
                />
            )}

            {receipt && <ReceiptModal receipt={receipt} currency={activeCurrency} onClose={() => setReceipt(null)} />}

            {cashLoaded && !cashSession && <OpenCashSessionModal error={cashError} busy={cashBusy} onSubmit={handleOpenCash} />}

            {cashLoaded && cashSession?.status === 'closed' && (
                <CashClosedSummaryModal session={cashSession} currency={activeCurrency} busy={cashBusy} onNewSession={handleNewCashSession} />
            )}

            {cashMovementOpen && cashSession?.status === 'open' && activeCashier && cashierUnlocked && (
                <CashMovementModal
                    session={cashSession}
                    currency={activeCurrency}
                    busy={cashBusy}
                    onClose={() => {
                        if (!cashBusy) {
                            setCashMovementOpen(false);
                        }
                    }}
                    onSubmit={handleCashMovement}
                />
            )}

            {closeCashOpen && cashSession?.status === 'open' && (
                <CloseCashSessionModal
                    session={cashSession}
                    currency={activeCurrency}
                    busy={cashBusy}
                    onClose={() => {
                        if (!cashBusy) {
                            setCloseCashOpen(false);
                        }
                    }}
                    onConfirm={handleCloseCash}
                />
            )}

            {queueOpen && (
                <QueueModal
                    currency={activeCurrency}
                    online={online}
                    syncStatus={syncStatus}
                    refreshKey={refreshKey}
                    onSync={onSync}
                    onClose={() => setQueueOpen(false)}
                    onOutboxChanged={onOutboxChanged}
                />
            )}

            {holdsOpen && (
                <div className="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-black/70 p-4 backdrop-blur-sm sm:items-center">
                    <div
                        className="w-full max-w-lg rounded-2xl border border-neutral-800 bg-neutral-900 shadow-2xl"
                        role="dialog"
                        aria-modal="true"
                        aria-label="Ventas en espera"
                    >
                        <div className="flex items-center justify-between border-b border-neutral-800 px-5 py-4">
                            <div>
                                <p className="text-xs tracking-wide text-neutral-400 uppercase">Ventas en espera</p>
                                <h2 className="text-lg font-semibold">{heldSales.length} guardadas</h2>
                            </div>
                            <button
                                type="button"
                                onClick={() => setHoldsOpen(false)}
                                className="rounded-lg p-2 text-neutral-400 hover:bg-neutral-800 hover:text-neutral-100"
                                aria-label="Cerrar"
                            >
                                <X className="size-5" />
                            </button>
                        </div>
                        <div className="space-y-2 p-4">
                            {heldSales.length === 0 ? (
                                <p className="text-center text-sm text-neutral-400">No hay ventas en espera.</p>
                            ) : (
                                heldSales.map((hold) => {
                                    const holdTotals = calculateCart(hold.cart).totals;

                                    return (
                                        <div
                                            key={hold.id}
                                            className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-neutral-800 bg-neutral-950/60 p-3"
                                        >
                                            <div>
                                                <p className="text-sm font-medium">{formatDateTime(hold.created_at)}</p>
                                                <p className="text-xs text-neutral-400">
                                                    {hold.cart.length} artículos · {money.format(holdTotals.total)}
                                                </p>
                                            </div>
                                            <div className="flex gap-2">
                                                <button
                                                    type="button"
                                                    onClick={() => void removeHold(hold.id)}
                                                    className="rounded-lg border border-neutral-700 px-3 py-1.5 text-xs text-neutral-300 hover:border-red-500/50 hover:text-red-300"
                                                >
                                                    Eliminar
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => void resumeHold(hold)}
                                                    className="rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-neutral-950 hover:bg-emerald-400"
                                                >
                                                    Retomar
                                                </button>
                                            </div>
                                        </div>
                                    );
                                })
                            )}
                        </div>
                    </div>
                </div>
            )}

            {returnsOpen && activeCashier && cashierUnlocked && cashSession?.status === 'open' && (
                <ReturnModal
                    token={token}
                    currency={activeCurrency}
                    cashSessionUuid={cashSession.uuid}
                    cashSessionOpen
                    cashier={activeCashier}
                    onClose={() => setReturnsOpen(false)}
                    onOutboxChanged={onOutboxChanged}
                    onUnauthorized={onUnauthorized}
                />
            )}

            {cashierGateOpen && (
                <CashierUnlockModal
                    loading={!cashiersLoaded}
                    cashiers={cashiers}
                    activeCashier={activeCashier}
                    online={online}
                    syncStatus={syncStatus}
                    onSync={onSync}
                    onUnlock={handleUnlockCashier}
                />
            )}
        </div>
    );
}
