import { RefreshCw, UserRound, X } from 'lucide-react';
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
import { buildCartLine, calculateCart, evaluateAdjustmentExpression, formatDateTime, quantityToApi, round3, type CartLine } from '../pricing';
import { buildReceipt, flushOutbox, isUnauthorized, queueSale, reserveNextFolio } from '../sales';
import type {
    PosCashier,
    PosCashMovementType,
    PosCashSessionLocal,
    PosCategory,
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
import PaymentModal, { type PaymentMethod, type PaymentSubmission } from './PaymentModal';
import PosCartView, { type HeldSale } from './PosCartView';
import PosDashboardView from './PosDashboardView';
import PosProductsView, { type PosStockInfo } from './PosProductsView';
import PosRail, { type PosView } from './PosRail';
import PosSalesView from './PosSalesView';
import QueueModal from './QueueModal';
import ReceiptModal from './ReceiptModal';
import ReturnModal from './ReturnModal';

interface PosTerminalProps {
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

export default function PosTerminal({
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
}: PosTerminalProps) {
    const [activeView, setActiveView] = useState<PosView>('sell');

    const [products, setProducts] = useState<PosProduct[]>([]);
    const [categories, setCategories] = useState<PosCategory[]>([]);
    const [taxes, setTaxes] = useState<Record<string, PosTax>>({});
    const [stockByProduct, setStockByProduct] = useState<Record<string, PosStockInfo>>({});
    const [loading, setLoading] = useState(true);

    const [search, setSearch] = useState('');
    const [focusSearchTick, setFocusSearchTick] = useState(0);
    const searchInputRef = useRef<HTMLInputElement>(null);

    const [cart, setCart] = useState<CartLine[]>([]);
    const [adjustmentExpression, setAdjustmentExpression] = useState('');
    const [adjustmentReason, setAdjustmentReason] = useState('');
    const [paymentType, setPaymentType] = useState<PaymentMethod>('cash');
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
    const [returnInitialReceipt, setReturnInitialReceipt] = useState<PosReceipt | null>(null);
    const [queueOpen, setQueueOpen] = useState(false);
    const [discountsInfo, setDiscountsInfo] = useState<PosDiscountsInfo | null>(null);
    const [discountEditing, setDiscountEditing] = useState<string | null>(null);
    const [isFullscreen, setIsFullscreen] = useState(false);

    const activeCurrency = device.tenant.currency ?? currency ?? 'MXN';
    const timeZone = device.tenant.timezone ?? null;
    const productByUuid = useMemo(
        () => Object.fromEntries(products.map((product) => [product.uuid, product])) as Record<string, PosProduct>,
        [products],
    );
    const money = useMemo(
        () => new Intl.NumberFormat('es', { style: 'currency', currency: activeCurrency, minimumFractionDigits: 2 }),
        [activeCurrency],
    );

    useEffect(() => {
        let cancelled = false;

        (async () => {
            setLoading(true);

            const [allProducts, allCategories, taxRows, stocks] = await Promise.all([
                db.products.orderBy('name').toArray(),
                db.categories.orderBy('name').toArray(),
                db.taxes.toArray(),
                device.warehouse.uuid ? db.stocks.where('warehouse_uuid').equals(device.warehouse.uuid).toArray() : Promise.resolve([]),
            ]);
            const taxMap: Record<string, PosTax> = {};
            taxRows.forEach((tax) => {
                taxMap[tax.uuid] = tax;
            });
            const stockMap: Record<string, PosStockInfo> = {};
            stocks.forEach((stock) => {
                stockMap[stock.product_uuid] = { quantity: stock.quantity, min_quantity: stock.min_quantity };
            });

            if (!cancelled) {
                setProducts(allProducts);
                setCategories(allCategories);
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

    const adjustmentAmount = useMemo(() => evaluateAdjustmentExpression(adjustmentExpression), [adjustmentExpression]);
    const { lines: calculatedLines, totals } = useMemo(() => calculateCart(cart, adjustmentAmount), [cart, adjustmentAmount]);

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

    const adjustmentError = useMemo(() => {
        if (totals.negative) {
            return 'El ajuste no puede dejar el total en negativo.';
        }

        if (totals.adjustment_amount < 0) {
            if (!activeCashier) {
                return 'Los ajustes negativos requieren un cajero desbloqueado.';
            }

            if (!['owner', 'admin'].includes(activeCashier.role)) {
                const effectivePercent = totals.base_total > 0 ? (Math.abs(totals.adjustment_amount) / totals.base_total) * 100 : 0;

                if (effectivePercent > discountLimitForCashier + 0.0001) {
                    return `El ajuste negativo supera el límite de descuento del cajero (${discountLimitForCashier}%).`;
                }
            }
        }

        return null;
    }, [totals.negative, totals.adjustment_amount, totals.base_total, activeCashier, discountLimitForCashier]);

    const searchResults = useMemo(() => {
        const term = search.trim().toLowerCase();

        if (term === '') {
            return [];
        }

        return products
            .filter(
                (product) =>
                    product.is_active &&
                    (product.name.toLowerCase().includes(term) ||
                        product.sku.toLowerCase().includes(term) ||
                        (product.barcode ?? '').toLowerCase().includes(term)),
            )
            .slice(0, 12);
    }, [products, search]);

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

    const handleAddFromSearch = (product: PosProduct) => {
        addProduct(product);
        setSearch('');
    };

    const handleAddFromCatalog = (product: PosProduct) => {
        addProduct(product);
        setActiveView('sell');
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

    const clearCart = () => {
        setCart([]);
        setAdjustmentExpression('');
        setAdjustmentReason('');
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
        const product = exact ?? (searchResults.length === 1 ? searchResults[0] : undefined);

        if (product) {
            handleAddFromSearch(product);
        }
    };

    const handleCalculatorKey = (key: string) => {
        setAdjustmentExpression((current) => {
            if (key === 'C') {
                return '';
            }

            if (key === '⌫') {
                return current.slice(0, -1);
            }

            if (current.length >= 32) {
                return current;
            }

            return current + key;
        });
    };

    const holdCurrentSale = async () => {
        if (cart.length === 0) {
            return;
        }

        const hold: HeldSale = {
            id: crypto.randomUUID(),
            created_at: new Date().toISOString(),
            cart,
            adjustment_expression: adjustmentExpression,
            adjustment_reason: adjustmentReason,
        };
        await persistHeld([...heldSales, hold]);
        clearCart();
    };

    const resumeHold = async (hold: HeldSale) => {
        if (cart.length > 0 && !window.confirm('¿Reemplazar el carrito actual con la venta en espera?')) {
            return;
        }

        setCart(hold.cart);
        setAdjustmentExpression(hold.adjustment_expression ?? '');
        setAdjustmentReason(hold.adjustment_reason ?? '');
        await persistHeld(heldSales.filter((entry) => entry.id !== hold.id));
        setHoldsOpen(false);
        setActiveView('sell');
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
        setActiveView('sell');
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
        if (
            cart.length === 0 ||
            cashSession?.status !== 'open' ||
            !cashierUnlocked ||
            !activeCashier ||
            discountError !== null ||
            adjustmentError !== null ||
            totals.negative
        ) {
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
                    setActiveView('sell');
                    setFocusSearchTick((value) => value + 1);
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
                    discountError === null &&
                    adjustmentError === null &&
                    !totals.negative
                ) {
                    setActiveView('sell');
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
        adjustmentError,
        totals.negative,
        receipt,
        paymentOpen,
        submitting,
        holdsOpen,
        queueOpen,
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

        if (adjustmentError !== null || totals.negative) {
            setSubmitError(adjustmentError ?? 'El ajuste no puede dejar el total en negativo.');
            return;
        }

        setSubmitting(true);
        setSubmitError(null);

        try {
            const uuid = crypto.randomUUID();
            const soldAt = new Date().toISOString();
            const { series, number } = await reserveNextFolio(token);
            const { lines, totals: cartTotals } = calculateCart(cart, adjustmentAmount);
            const trimmedReason = adjustmentReason.trim();
            const payloadAdjustmentReason =
                Math.abs(cartTotals.adjustment_amount) > 0.0001 && trimmedReason !== '' ? trimmedReason.slice(0, 120) : null;

            const payload: PosSalePayload = {
                uuid,
                series,
                number,
                sold_at: soldAt,
                cash_session_uuid: cashSession.uuid,
                cashier_uuid: activeCashier.uuid,
                tip_amount: submission.tipAmount,
                adjustment_amount: cartTotals.adjustment_amount.toFixed(2),
                adjustment_reason: payloadAdjustmentReason,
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
                adjustmentAmount: cartTotals.adjustment_amount.toFixed(2),
                adjustmentReason: payloadAdjustmentReason,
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
                    clearCart();
                    setPaymentOpen(false);
                    setSubmitError(null);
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
                    clearCart();
                    setPaymentOpen(false);
                    setSubmitError(null);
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
                    clearCart();
                    setPaymentOpen(false);
                    setSubmitError(null);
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
                clearCart();
                setPaymentOpen(false);
                setSubmitError(null);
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

    const openReturnsModal = () => {
        setReturnInitialReceipt(null);
        setReturnsOpen(true);
    };

    const openReturnForReceipt = (selectedReceipt: PosReceipt) => {
        setReturnInitialReceipt(selectedReceipt);
        setReturnsOpen(true);
    };

    const closeReturnsModal = () => {
        setReturnsOpen(false);
        setReturnInitialReceipt(null);
    };

    return (
        <div className="flex h-dvh flex-col-reverse overflow-hidden bg-neutral-950 text-neutral-100 md:flex-row">
            <div className="flex min-h-0 min-w-0 flex-1 flex-col">
                <header className="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-neutral-800 bg-neutral-900/80 px-4 py-2.5 backdrop-blur sm:px-5">
                    <div className="min-w-0">
                        <p className="text-[10px] font-semibold tracking-[0.2em] text-emerald-400 uppercase">Punto de venta</p>
                        <h1 className="truncate text-base font-semibold tracking-tight sm:text-lg">
                            {tenantName} · {device.name}
                        </h1>
                        <p className="text-[11px] text-neutral-400">
                            {device.branch.name ?? 'Sucursal'} · {device.warehouse.name ?? 'Almacén'}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 text-xs">
                        {cashierUnlocked && activeCashier && (
                            <span
                                data-testid="pos-cashier-status"
                                className="inline-flex items-center gap-1.5 rounded-full bg-indigo-500/15 px-2.5 py-1 font-medium text-indigo-300"
                            >
                                <UserRound className="size-3.5" />
                                {activeCashier.name || 'Cajero'}
                            </span>
                        )}

                        {cashSession?.status === 'open' && (
                            <span
                                data-testid="pos-cash-status"
                                className="inline-flex items-center gap-1.5 rounded-full bg-sky-500/15 px-2.5 py-1 font-medium text-sky-300"
                            >
                                Caja abierta · {money.format(Number(cashSession.opening_amount))}
                                {cashSession.sync_status === 'pending' ? ' · pendiente' : ''}
                            </span>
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
                            data-testid="pos-sync-button"
                            onClick={onSync}
                            disabled={!online || syncStatus.status === 'syncing'}
                            className="inline-flex h-9 items-center gap-2 rounded-lg border border-neutral-700 px-3 font-medium text-neutral-200 transition-colors hover:border-neutral-500 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <RefreshCw className={`size-3.5 ${syncStatus.status === 'syncing' ? 'animate-spin' : ''}`} />
                            {syncStatus.status === 'syncing' ? 'Sincronizando…' : 'Sincronizar'}
                        </button>
                    </div>
                </header>

                {updateAvailable && (
                    <div
                        data-testid="pos-update-banner"
                        className="mx-4 mt-2 flex shrink-0 flex-wrap items-center justify-between gap-2 rounded-xl border border-sky-500/40 bg-sky-500/10 px-3 py-2 text-xs text-sky-200"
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

                <div className="flex shrink-0 flex-wrap items-center gap-x-4 gap-y-0.5 border-b border-neutral-800/70 bg-neutral-900/40 px-4 py-1.5 text-[11px] text-neutral-500">
                    <span>Última sincronización: {formatDateTime(syncStatus.lastSyncAt)}</span>
                    {syncStatus.status === 'error' && syncStatus.message && <span className="text-red-400">{syncStatus.message}</span>}
                    {syncStatus.status === 'idle' && syncStatus.message && <span className="text-emerald-400">{syncStatus.message}</span>}
                    {syncStatus.retrying && (
                        <span data-testid="pos-sync-retry" className="text-amber-300">
                            Reintento automático programado (intento {syncStatus.retryAttempt ?? 1}).
                        </span>
                    )}
                </div>

                <main className="min-h-0 flex-1 overflow-hidden">
                    {activeView === 'dashboard' && (
                        <PosDashboardView
                            currency={activeCurrency}
                            device={device}
                            refreshKey={refreshKey}
                            cashSession={cashSession}
                            cashLoaded={cashLoaded}
                            activeCashier={activeCashier}
                            cashierUnlocked={cashierUnlocked}
                            online={online}
                            syncStatus={syncStatus}
                            queuedCount={queuedCount}
                            onNavigate={(view) => setActiveView(view)}
                        />
                    )}

                    {activeView === 'sell' && (
                        <PosCartView
                            currency={activeCurrency}
                            loading={loading}
                            stockByProduct={stockByProduct}
                            productByUuid={productByUuid}
                            cart={cart}
                            calculatedLines={calculatedLines}
                            totals={totals}
                            search={search}
                            onSearchChange={setSearch}
                            searchInputRef={searchInputRef}
                            focusSearchTick={focusSearchTick}
                            searchResults={searchResults}
                            onSearchKeyDown={handleSearchKeyDown}
                            onAddProduct={handleAddFromSearch}
                            onRemoveLine={removeLine}
                            onChangeQuantity={changeQuantity}
                            discountEditing={discountEditing}
                            onDiscountEditingChange={setDiscountEditing}
                            onUpdateLineDiscount={updateLineDiscount}
                            discountError={discountError}
                            discountLimitForCashier={discountLimitForCashier}
                            activeCashier={activeCashier}
                            heldSalesCount={heldSales.length}
                            onHoldCurrent={() => void holdCurrentSale()}
                            onOpenHolds={() => setHoldsOpen(true)}
                            adjustmentExpression={adjustmentExpression}
                            onCalculatorKey={handleCalculatorKey}
                            adjustmentError={adjustmentError}
                            adjustmentReason={adjustmentReason}
                            onAdjustmentReasonChange={setAdjustmentReason}
                            paymentType={paymentType}
                            onPaymentTypeChange={setPaymentType}
                            onPay={openPayment}
                            timeZone={timeZone}
                        />
                    )}

                    {activeView === 'products' && (
                        <PosProductsView
                            currency={activeCurrency}
                            products={products}
                            categories={categories}
                            stockByProduct={stockByProduct}
                            loading={loading}
                            onAddProduct={handleAddFromCatalog}
                        />
                    )}

                    {activeView === 'sales' && (
                        <PosSalesView
                            currency={activeCurrency}
                            device={device}
                            refreshKey={refreshKey}
                            cashierUnlocked={cashierUnlocked}
                            hasActiveCashier={activeCashier !== null}
                            onReprint={(selectedReceipt) => setReceipt(selectedReceipt)}
                            onReturn={openReturnForReceipt}
                        />
                    )}
                </main>
            </div>

            <PosRail
                activeView={activeView}
                onNavigate={setActiveView}
                queuedCount={queuedCount}
                hasOpenCashSession={cashSession?.status === 'open'}
                cashierUnlocked={cashierUnlocked}
                hasActiveCashier={activeCashier !== null}
                cashBusy={cashBusy}
                online={online}
                syncStatus={syncStatus.status}
                fullscreenSupported={fullscreenSupported}
                isFullscreen={isFullscreen}
                onQueue={() => setQueueOpen(true)}
                onCashMovement={() => setCashMovementOpen(true)}
                onReturns={openReturnsModal}
                onCloseCash={() => setCloseCashOpen(true)}
                onLock={() => setCashierUnlocked(false)}
                onSync={onSync}
                onFullscreen={() => void toggleFullscreen()}
                onUnpair={unpair}
            />

            {paymentOpen && (
                <PaymentModal
                    total={totals.total}
                    currency={activeCurrency}
                    submitting={submitting}
                    error={submitError}
                    initialMethod={paymentType}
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
                        data-testid="pos-holds-modal"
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
                                    const holdTotals = calculateCart(
                                        hold.cart,
                                        evaluateAdjustmentExpression(hold.adjustment_expression ?? ''),
                                    ).totals;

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

            {returnsOpen && activeCashier && cashierUnlocked && (
                <ReturnModal
                    token={token}
                    currency={activeCurrency}
                    cashSessionUuid={cashSession?.status === 'open' ? cashSession.uuid : null}
                    cashSessionOpen={cashSession?.status === 'open'}
                    cashier={activeCashier}
                    initialReceipt={returnInitialReceipt}
                    onClose={closeReturnsModal}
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
