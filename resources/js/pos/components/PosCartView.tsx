import { PauseCircle, Percent, Plus, Search, Trash2 } from 'lucide-react';
import { KeyboardEventHandler, RefObject, useEffect, useMemo, useState } from 'react';
import { formatQuantity, productInitials, type CalculatedLine, type CartLine, type CartTotals } from '../pricing';
import type { PosCashier, PosProduct } from '../types';
import type { PaymentMethod } from './PaymentModal';
import PosProductImage from './PosProductImage';
import type { PosStockInfo } from './PosProductsView';

export interface HeldSale {
    id: string;
    created_at: string;
    cart: CartLine[];
    adjustment_expression?: string;
    adjustment_reason?: string;
}

interface PosCartViewProps {
    currency: string;
    loading: boolean;
    stockByProduct: Record<string, PosStockInfo>;
    productByUuid: Record<string, PosProduct>;
    cart: CartLine[];
    calculatedLines: CalculatedLine[];
    totals: CartTotals;
    search: string;
    onSearchChange: (value: string) => void;
    searchInputRef: RefObject<HTMLInputElement | null>;
    focusSearchTick: number;
    searchResults: PosProduct[];
    onSearchKeyDown: KeyboardEventHandler<HTMLInputElement>;
    onAddProduct: (product: PosProduct) => void;
    onRemoveLine: (productUuid: string) => void;
    onChangeQuantity: (productUuid: string, delta: number) => void;
    discountEditing: string | null;
    onDiscountEditingChange: (productUuid: string | null) => void;
    onUpdateLineDiscount: (productUuid: string, patch: Partial<Pick<CartLine, 'discount_type' | 'discount_value' | 'discount_reason'>>) => void;
    discountError: string | null;
    discountLimitForCashier: number;
    activeCashier: PosCashier | null;
    heldSalesCount: number;
    onHoldCurrent: () => void;
    onOpenHolds: () => void;
    adjustmentExpression: string;
    onCalculatorKey: (key: string) => void;
    adjustmentError: string | null;
    adjustmentReason: string;
    onAdjustmentReasonChange: (value: string) => void;
    paymentType: PaymentMethod;
    onPaymentTypeChange: (value: PaymentMethod) => void;
    onPay: () => void;
    timeZone: string | null;
}

const KEYPAD_ROWS = [
    ['7', '8', '9', '/'],
    ['4', '5', '6', '*'],
    ['1', '2', '3', '-'],
    ['0', '.', 'C', '+'],
] as const;

const KEY_LABELS: Record<string, string> = {
    '/': 'Dividir',
    '*': 'Multiplicar',
    '-': 'Restar',
    '+': 'Sumar',
    '.': 'Punto decimal',
    C: 'Limpiar ajuste',
};

function keySlug(key: string): string {
    switch (key) {
        case '/':
            return 'div';
        case '*':
            return 'mul';
        case '-':
            return 'sub';
        case '+':
            return 'add';
        case '.':
            return 'dot';
        case 'C':
            return 'clear';
        default:
            return key;
    }
}

function formatClock(date: Date, timeZone: string | null): string {
    try {
        return new Intl.DateTimeFormat('es-MX', {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: true,
            timeZone: timeZone ?? undefined,
        }).format(date);
    } catch {
        return new Intl.DateTimeFormat('es-MX', {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: true,
        }).format(date);
    }
}

export default function PosCartView({
    currency,
    loading,
    stockByProduct,
    productByUuid,
    cart,
    calculatedLines,
    totals,
    search,
    onSearchChange,
    searchInputRef,
    focusSearchTick,
    searchResults,
    onSearchKeyDown,
    onAddProduct,
    onRemoveLine,
    onChangeQuantity,
    discountEditing,
    onDiscountEditingChange,
    onUpdateLineDiscount,
    discountError,
    discountLimitForCashier,
    activeCashier,
    heldSalesCount,
    onHoldCurrent,
    onOpenHolds,
    adjustmentExpression,
    onCalculatorKey,
    adjustmentError,
    adjustmentReason,
    onAdjustmentReasonChange,
    paymentType,
    onPaymentTypeChange,
    onPay,
    timeZone,
}: PosCartViewProps) {
    const [now, setNow] = useState(() => new Date());

    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 1000);

        return () => window.clearInterval(timer);
    }, []);

    useEffect(() => {
        if (focusSearchTick > 0) {
            searchInputRef.current?.focus();
            searchInputRef.current?.select();
        }
    }, [focusSearchTick, searchInputRef]);

    const money = useMemo(() => new Intl.NumberFormat('es', { style: 'currency', currency, minimumFractionDigits: 2 }), [currency]);
    const itemCount = useMemo(() => calculatedLines.reduce((sum, line) => sum + line.quantity, 0), [calculatedLines]);
    const trimmedSearch = search.trim();
    const reasonVisible = adjustmentExpression.trim() !== '' || Math.abs(totals.adjustment_amount) > 0.001;
    const payDisabled = cart.length === 0 || discountError !== null || adjustmentError !== null || totals.negative;

    return (
        <div data-testid="pos-sell-view" className="flex h-full min-h-0 flex-col lg:flex-row">
            <section className="flex min-h-0 flex-1 flex-col overflow-hidden bg-neutral-950 p-3 sm:p-4">
                <div className="flex shrink-0 flex-wrap items-start justify-between gap-2 pb-3">
                    <div>
                        <h1 className="text-xl font-bold tracking-tight sm:text-2xl">Productos</h1>
                        <p className="text-xs text-neutral-500">Carrito de venta</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {heldSalesCount > 0 && (
                            <button
                                type="button"
                                data-testid="pos-holds-open"
                                onClick={onOpenHolds}
                                className="h-9 rounded-lg border border-neutral-700 px-3 text-xs font-medium text-neutral-300 transition-colors hover:border-neutral-500"
                            >
                                En espera ({heldSalesCount})
                            </button>
                        )}
                        <button
                            type="button"
                            data-testid="pos-hold-sale"
                            onClick={onHoldCurrent}
                            disabled={cart.length === 0}
                            title="Poner venta en espera"
                            aria-label="Poner venta en espera"
                            className="inline-flex size-9 items-center justify-center rounded-lg border border-neutral-700 text-neutral-300 transition-colors hover:border-neutral-500 disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            <PauseCircle className="size-4" />
                        </button>
                        <span data-testid="pos-clock" className="rounded-lg bg-neutral-800/90 px-3 py-1.5 text-sm font-medium text-neutral-100">
                            Hora: {formatClock(now, timeZone)}
                        </span>
                    </div>
                </div>

                <div className="min-h-0 flex-1 overflow-y-auto pr-1">
                    {loading ? (
                        <p className="mt-10 text-center text-sm text-neutral-500">Cargando catálogo local…</p>
                    ) : cart.length === 0 ? (
                        <div className="mt-8 flex flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-neutral-800 p-10 text-center text-sm text-neutral-500">
                            <p>El carrito está vacío.</p>
                            <p>Busca o escanea un producto (F2) o agrégalo desde la vista Productos.</p>
                        </div>
                    ) : (
                        <ul className="space-y-2.5">
                            {calculatedLines.map((line) => {
                                const stock = stockByProduct[line.product_uuid];

                                return (
                                    <li
                                        key={line.product_uuid}
                                        data-testid={`pos-cart-item-${line.sku}`}
                                        className="rounded-2xl border border-neutral-800 bg-neutral-900/80 p-3 sm:p-4"
                                    >
                                        <div className="flex flex-wrap items-center gap-3 sm:flex-nowrap">
                                            {productByUuid[line.product_uuid] ? (
                                                <PosProductImage
                                                    product={productByUuid[line.product_uuid]}
                                                    testId={`pos-cart-image-${line.sku}`}
                                                    eager
                                                />
                                            ) : (
                                                <div className="flex size-14 shrink-0 items-center justify-center rounded-xl bg-neutral-800 text-lg font-bold text-emerald-300">
                                                    {productInitials(line.name)}
                                                </div>
                                            )}
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate font-semibold text-neutral-100">{line.name}</p>
                                                <p className="text-xs text-neutral-400">
                                                    Precio: {money.format(Number(line.unit_price))} · {line.sku}
                                                    {stock ? ` · Stock ${formatQuantity(Number(stock.quantity))}` : ''}
                                                </p>
                                                <p className="mt-0.5 text-sm font-bold text-neutral-100" data-testid={`pos-line-total-${line.sku}`}>
                                                    Total: {money.format(line.line_total)}
                                                </p>
                                                {line.discount_amount > 0 && discountEditing !== line.product_uuid && (
                                                    <p className="mt-0.5 text-[11px] text-amber-300">
                                                        Descuento -{money.format(line.discount_amount)}
                                                        {line.discount_reason ? ` · ${line.discount_reason}` : ''}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => onChangeQuantity(line.product_uuid, -1)}
                                                    className="flex size-9 items-center justify-center rounded-xl bg-neutral-800 text-lg leading-none text-neutral-100 transition-colors hover:bg-neutral-700"
                                                    aria-label={`Quitar uno de ${line.name}`}
                                                >
                                                    −
                                                </button>
                                                <span data-testid={`pos-line-qty-${line.sku}`} className="min-w-8 text-center text-sm font-semibold">
                                                    {formatQuantity(line.quantity)}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() => onChangeQuantity(line.product_uuid, 1)}
                                                    className="flex size-9 items-center justify-center rounded-xl bg-neutral-800 text-neutral-100 transition-colors hover:bg-neutral-700"
                                                    aria-label={`Agregar uno de ${line.name}`}
                                                >
                                                    <Plus className="size-4" />
                                                </button>
                                            </div>

                                            <div className="flex items-center gap-1">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        onDiscountEditingChange(discountEditing === line.product_uuid ? null : line.product_uuid)
                                                    }
                                                    className={`rounded-lg p-2 transition-colors ${
                                                        line.discount_amount > 0
                                                            ? 'bg-amber-500/15 text-amber-300'
                                                            : 'text-neutral-400 hover:bg-neutral-800 hover:text-neutral-100'
                                                    }`}
                                                    aria-label={`Descuento de línea de ${line.name}`}
                                                    title="Descuento de línea"
                                                >
                                                    <Percent className="size-4" />
                                                </button>
                                                <button
                                                    type="button"
                                                    data-testid={`pos-line-remove-${line.sku}`}
                                                    onClick={() => onRemoveLine(line.product_uuid)}
                                                    className="rounded-lg border border-red-500/50 p-2 text-red-400 transition-colors hover:bg-red-500/10 hover:text-red-300"
                                                    aria-label={`Eliminar ${line.name}`}
                                                    title="Eliminar línea"
                                                >
                                                    <Trash2 className="size-4" />
                                                </button>
                                            </div>
                                        </div>

                                        {discountEditing === line.product_uuid && (
                                            <div className="mt-3 space-y-2 rounded-xl border border-neutral-800 bg-neutral-950/70 p-2.5 text-xs">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <select
                                                        value={line.discount_type ?? 'percent'}
                                                        onChange={(event) =>
                                                            onUpdateLineDiscount(line.product_uuid, {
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
                                                            onUpdateLineDiscount(line.product_uuid, { discount_value: event.target.value })
                                                        }
                                                        data-testid={`pos-line-discount-${line.product_uuid}`}
                                                        className="h-8 w-20 rounded-lg border border-neutral-700 bg-neutral-950 px-2 text-right text-xs text-neutral-100 focus:border-emerald-500 focus:outline-none"
                                                    />
                                                    <input
                                                        type="text"
                                                        maxLength={120}
                                                        value={line.discount_reason ?? ''}
                                                        onChange={(event) =>
                                                            onUpdateLineDiscount(line.product_uuid, { discount_reason: event.target.value })
                                                        }
                                                        placeholder="Motivo (opcional)"
                                                        className="h-8 min-w-0 flex-1 rounded-lg border border-neutral-700 bg-neutral-950 px-2 text-xs text-neutral-100 focus:border-emerald-500 focus:outline-none"
                                                    />
                                                    <button
                                                        type="button"
                                                        onClick={() => onDiscountEditingChange(null)}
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
                                                                onUpdateLineDiscount(line.product_uuid, {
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
                                );
                            })}
                        </ul>
                    )}
                </div>
            </section>

            <aside className="pos-sell-aside flex w-full shrink-0 flex-col border-t border-neutral-800 bg-neutral-900 lg:w-[350px] lg:border-t-0 lg:border-l xl:w-[370px]">
                <div data-testid="pos-sell-aside-body" className="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto p-3 sm:p-4">
                    <div className="relative">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-neutral-500" />
                        <input
                            ref={searchInputRef}
                            type="search"
                            data-testid="pos-search-input"
                            value={search}
                            onChange={(event) => onSearchChange(event.target.value)}
                            onKeyDown={onSearchKeyDown}
                            placeholder="Buscar producto… (F2)"
                            autoComplete="off"
                            className="pos-sell-search h-11 w-full rounded-xl border border-neutral-800 bg-neutral-950 pr-4 pl-10 text-sm text-neutral-100 placeholder:text-neutral-500 focus:border-emerald-500 focus:outline-none"
                        />
                        {trimmedSearch !== '' && (
                            <div className="absolute inset-x-0 top-full z-30 mt-1 max-h-64 overflow-y-auto rounded-xl border border-neutral-700 bg-neutral-900 shadow-2xl">
                                {searchResults.length === 0 ? (
                                    <p className="p-3 text-sm text-neutral-400">Sin productos que coincidan con “{search.trim()}”.</p>
                                ) : (
                                    <ul>
                                        {searchResults.map((product) => {
                                            const stock = stockByProduct[product.uuid];

                                            return (
                                                <li key={product.uuid}>
                                                    <button
                                                        type="button"
                                                        data-testid={`pos-search-result-${product.sku}`}
                                                        onClick={() => onAddProduct(product)}
                                                        className="flex w-full items-center justify-between gap-3 px-3 py-2 text-left transition-colors hover:bg-neutral-800"
                                                    >
                                                        <span className="flex min-w-0 items-center gap-2.5">
                                                            <PosProductImage
                                                                product={product}
                                                                eager
                                                                testId={`pos-search-image-${product.sku}`}
                                                                className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-neutral-800 text-xs font-bold text-emerald-300"
                                                            />
                                                            <span className="min-w-0">
                                                                <span className="block truncate text-sm font-medium text-neutral-100">
                                                                    {product.name}
                                                                </span>
                                                                <span className="block font-mono text-[11px] text-neutral-500">
                                                                    {product.sku}
                                                                    {product.barcode ? ` · ${product.barcode}` : ''}
                                                                </span>
                                                            </span>
                                                        </span>
                                                        <span className="shrink-0 text-right">
                                                            <span className="block text-sm font-semibold text-emerald-300">
                                                                {money.format(Number(product.price))}
                                                            </span>
                                                            <span className="block text-[11px] text-neutral-500">
                                                                {product.track_stock
                                                                    ? `Stock ${formatQuantity(Number(stock?.quantity ?? 0))}`
                                                                    : 'Sin stock'}
                                                            </span>
                                                        </span>
                                                    </button>
                                                </li>
                                            );
                                        })}
                                    </ul>
                                )}
                            </div>
                        )}
                    </div>

                    <label className="flex items-center gap-2 text-sm text-neutral-300">
                        <span className="shrink-0">Tipo:</span>
                        <select
                            data-testid="pos-payment-type"
                            value={paymentType}
                            onChange={(event) => onPaymentTypeChange(event.target.value as PaymentMethod)}
                            className="pos-sell-type h-10 min-w-0 flex-1 rounded-xl border border-neutral-800 bg-neutral-950 px-3 text-sm font-medium text-neutral-100 focus:border-emerald-500 focus:outline-none"
                        >
                            <option value="cash">EFECTIVO</option>
                            <option value="card">TARJETA</option>
                            <option value="transfer">TRANSFERENCIA</option>
                        </select>
                    </label>

                    <div className="pos-sell-summary space-y-1.5 text-sm">
                        <div className="flex justify-between text-neutral-300">
                            <span>Productos</span>
                            <span data-testid="pos-cart-count">{formatQuantity(itemCount)}</span>
                        </div>
                        <div className="flex justify-between text-neutral-300">
                            <span>Subtotal</span>
                            <span data-testid="pos-cart-subtotal">{money.format(totals.subtotal)}</span>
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
                        <div className="flex justify-between text-neutral-300" data-testid="pos-adjustment-row">
                            <span>Ajuste</span>
                            <span>{money.format(totals.adjustment_amount)}</span>
                        </div>
                        <div className="pos-sell-total flex items-baseline justify-between border-t border-neutral-700 pt-2 text-xl font-bold">
                            <span>Total</span>
                            <span data-testid="pos-cart-total">{money.format(totals.total)}</span>
                        </div>
                        {reasonVisible && (
                            <input
                                type="text"
                                data-testid="pos-adjustment-reason"
                                value={adjustmentReason}
                                onChange={(event) => onAdjustmentReasonChange(event.target.value)}
                                maxLength={120}
                                placeholder="Motivo del ajuste (opcional)"
                                aria-label="Motivo del ajuste a la cuenta"
                                className="pos-sell-reason mt-1 h-9 w-full rounded-lg border border-neutral-800 bg-neutral-950 px-3 text-xs text-neutral-100 placeholder:text-neutral-500 focus:border-emerald-500 focus:outline-none"
                            />
                        )}
                    </div>

                    <div className="flex items-center gap-2">
                        <input
                            type="text"
                            readOnly
                            data-testid="pos-adjustment-display"
                            value={adjustmentExpression}
                            placeholder="0"
                            aria-label="Expresión del ajuste a la cuenta"
                            className="pos-sell-display h-11 min-w-0 flex-1 rounded-xl border border-neutral-700 bg-neutral-950 px-3 text-right text-lg font-semibold text-neutral-100 focus:outline-none"
                        />
                        <button
                            type="button"
                            data-testid="pos-adjustment-backspace"
                            onClick={() => onCalculatorKey('⌫')}
                            aria-label="Borrar último carácter del ajuste"
                            title="Borrar"
                            className="pos-sell-backspace flex h-11 w-14 shrink-0 items-center justify-center rounded-xl bg-red-500 text-xl font-bold text-white transition-colors hover:bg-red-400"
                        >
                            ←
                        </button>
                    </div>

                    <div className="pos-sell-keypad grid grid-cols-4 gap-2" role="group" aria-label="Teclado de ajuste a la cuenta">
                        {KEYPAD_ROWS.flat().map((key) => (
                            <button
                                key={key}
                                type="button"
                                data-testid={`pos-adjustment-key-${keySlug(key)}`}
                                onClick={() => onCalculatorKey(key)}
                                aria-label={KEY_LABELS[key] ?? key}
                                className="pos-sell-key h-10 rounded-xl bg-neutral-800 text-lg font-bold text-neutral-100 transition-colors hover:bg-neutral-700 active:bg-neutral-600"
                            >
                                {key}
                            </button>
                        ))}
                    </div>

                    {discountError && (
                        <p
                            data-testid="pos-discount-error"
                            className="rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-xs text-red-300"
                        >
                            {discountError}
                        </p>
                    )}
                    {adjustmentError && (
                        <p
                            data-testid="pos-adjustment-error"
                            className="rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-xs text-red-300"
                        >
                            {adjustmentError}
                        </p>
                    )}
                </div>

                <div data-testid="pos-sell-aside-footer" className="pos-sell-aside-footer shrink-0 border-t border-neutral-800 p-3 sm:p-4">
                    <button
                        type="button"
                        data-testid="pos-pay-open"
                        onClick={onPay}
                        disabled={payDisabled}
                        className="pos-sell-pay h-14 w-full rounded-xl bg-emerald-500 text-lg font-bold text-neutral-950 transition-colors hover:bg-emerald-400 disabled:cursor-not-allowed disabled:opacity-40"
                    >
                        Cobrar
                    </button>
                    <p className="pos-sell-hint mt-1.5 text-center text-[11px] text-neutral-500">F2 buscar · F4 cobrar</p>
                </div>
            </aside>
        </div>
    );
}
