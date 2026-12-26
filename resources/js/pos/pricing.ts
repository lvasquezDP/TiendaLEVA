import type { PosProduct, PosTax } from './types';

export interface CartLine {
    product_uuid: string;
    name: string;
    sku: string;
    quantity: number;
    unit_price: string;
    discount_type?: 'percent' | 'amount';
    discount_value?: string;
    discount_reason?: string;
    tax_rate: string;
    tax_included: boolean;
}

export interface CalculatedLine extends CartLine {
    gross_base: number;
    discount_amount: number;
    line_subtotal: number;
    line_tax: number;
    line_total: number;
}

export interface CartTotals {
    subtotal: number;
    discount_total: number;
    tax_total: number;
    base_total: number;
    adjustment_amount: number;
    total: number;
    negative: boolean;
}

export function round2(value: number): number {
    return Math.round((value + Number.EPSILON) * 100) / 100;
}

export function round3(value: number): number {
    return Math.round((value + Number.EPSILON) * 1000) / 1000;
}

/**
 * Misma convención que PurchaseManager/SaleSyncService: si tax_included es
 * true, unitPrice ya incluye impuesto; si no, se suma sobre el subtotal.
 */
export function calculateLine(
    quantity: number,
    unitPrice: number,
    taxRate: number,
    taxIncluded: boolean,
    discountType: 'percent' | 'amount' | null = null,
    discountValue = 0,
): { subtotal: number; tax: number; total: number; discount: number; gross_base: number } {
    const grossBase = round2(quantity * unitPrice);
    let discount = 0;

    if (discountType === 'percent') {
        discount = round2((grossBase * Math.min(100, Math.max(0, discountValue))) / 100);
    } else if (discountType === 'amount') {
        discount = round2(Math.min(grossBase, Math.max(0, discountValue)));
    }

    const base = round2(grossBase - discount);

    if (taxIncluded) {
        const subtotal = round2(base / (1 + taxRate / 100));
        const tax = round2(base - subtotal);
        return { subtotal, tax, total: round2(subtotal + tax), discount, gross_base: grossBase };
    }

    const subtotal = base;
    const tax = round2(subtotal * (taxRate / 100));
    return { subtotal, tax, total: round2(subtotal + tax), discount, gross_base: grossBase };
}

export function calculateCart(lines: CartLine[], adjustmentAmount = 0): { lines: CalculatedLine[]; totals: CartTotals } {
    const calculated = lines.map((line) => {
        const discountValue = Number(line.discount_value ?? 0);
        const result = calculateLine(
            line.quantity,
            Number(line.unit_price),
            Number(line.tax_rate),
            line.tax_included,
            line.discount_type ?? null,
            Number.isFinite(discountValue) ? discountValue : 0,
        );

        return {
            ...line,
            gross_base: result.gross_base,
            discount_amount: result.discount,
            line_subtotal: result.subtotal,
            line_tax: result.tax,
            line_total: result.total,
        };
    });

    const subtotal = round2(calculated.reduce((sum, line) => sum + line.line_subtotal, 0));
    const discountTotal = round2(calculated.reduce((sum, line) => sum + line.discount_amount, 0));
    const taxTotal = round2(calculated.reduce((sum, line) => sum + line.line_tax, 0));
    const baseTotal = round2(calculated.reduce((sum, line) => sum + line.line_total, 0));
    const parsedAdjustment = Number(adjustmentAmount);
    const adjustment = round2(Number.isFinite(parsedAdjustment) ? parsedAdjustment : 0);
    const rawTotal = round2(baseTotal + adjustment);
    const total = Math.max(0, rawTotal);

    return {
        lines: calculated,
        totals: {
            subtotal,
            discount_total: discountTotal,
            tax_total: taxTotal,
            base_total: baseTotal,
            adjustment_amount: adjustment,
            total,
            negative: rawTotal < -0.0001,
        },
    };
}

/**
 * Evaluador aritmético seguro para el teclado de ajuste (sin eval/Function).
 * Soporta + - * / con precedencia estándar, decimales y signo unario, igual
 * que la calculadora del sistema referente. Devuelve null si la expresión
 * está incompleta o es inválida.
 */
export function evaluateArithmeticExpression(expression: string): number | null {
    const input = expression.replace(/\s+/g, '');

    if (input === '') {
        return null;
    }

    let index = 0;

    const fail = (): never => {
        throw new Error('invalid-expression');
    };

    const parseNumber = (): number => {
        const match = /^(\d+(?:\.\d*)?|\.\d+)/.exec(input.slice(index));

        if (!match) {
            return fail();
        }

        index += match[0].length;

        return Number(match[0]);
    };

    const parseExpression = (): number => {
        let value = parseTerm();

        while (index < input.length && (input[index] === '+' || input[index] === '-')) {
            const operator = input[index];
            index += 1;
            const right = parseTerm();
            value = operator === '+' ? value + right : value - right;
        }

        return value;
    };

    const parseTerm = (): number => {
        let value = parseFactor();

        while (index < input.length && (input[index] === '*' || input[index] === '/')) {
            const operator = input[index];
            index += 1;
            const right = parseFactor();

            if (operator === '/') {
                if (right === 0) {
                    return fail();
                }

                value /= right;
            } else {
                value *= right;
            }
        }

        return value;
    };

    const parseFactor = (): number => {
        if (input[index] === '+') {
            index += 1;
            return parseFactor();
        }

        if (input[index] === '-') {
            index += 1;
            return -parseFactor();
        }

        if (input[index] === '(') {
            index += 1;
            const value = parseExpression();

            if (input[index] !== ')') {
                return fail();
            }

            index += 1;

            return value;
        }

        return parseNumber();
    };

    try {
        const result = parseExpression();

        if (index !== input.length || !Number.isFinite(result)) {
            return null;
        }

        return result;
    } catch {
        return null;
    }
}

export function evaluateAdjustmentExpression(expression: string): number {
    const result = evaluateArithmeticExpression(expression);
    const rounded = result === null ? 0 : round2(result);

    return Object.is(rounded, -0) ? 0 : rounded;
}

export function buildCartLine(product: PosProduct, tax: PosTax | undefined, quantity: number): CartLine {
    return {
        product_uuid: product.uuid,
        name: product.name,
        sku: product.sku,
        quantity: round3(quantity),
        unit_price: product.price,
        discount_type: 'percent',
        discount_value: '0',
        discount_reason: '',
        tax_rate: tax?.rate ?? '0.00',
        tax_included: tax?.is_included ?? false,
    };
}

export function quantityToApi(value: number): string {
    return String(round3(value));
}

export function formatMoney(value: number, currency: string): string {
    return new Intl.NumberFormat('es', {
        style: 'currency',
        currency,
        minimumFractionDigits: 2,
    }).format(value);
}

export function formatQuantity(value: number): string {
    return value.toLocaleString('es', { maximumFractionDigits: 3 });
}

export function formatDateTime(iso: string | null | undefined): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(iso));
}

export function unitLabel(unit: string): string {
    switch (unit) {
        case 'unit':
            return 'Unidad';
        case 'kg':
            return 'Kilogramo';
        case 'g':
            return 'Gramo';
        case 'l':
            return 'Litro';
        case 'ml':
            return 'Mililitro';
        case 'pack':
            return 'Paquete';
        case 'box':
            return 'Caja';
        default:
            return unit;
    }
}

export function productInitials(name: string): string {
    const words = name
        .trim()
        .split(/\s+/)
        .filter((word) => word.length > 0);

    if (words.length === 0) {
        return '?';
    }

    const initials = words.length >= 2 ? `${words[0][0]}${words[1][0]}` : words[0].slice(0, 2);

    return initials.toUpperCase();
}

export function describeReviewReason(reason: Record<string, unknown>): string {
    switch (reason.type) {
        case 'insufficient_stock':
            return `Stock insuficiente: ${String(reason.product_name ?? 'producto')} (solicitado ${String(reason.requested ?? '')}, disponible ${String(reason.available ?? '')}).`;
        case 'totals_mismatch':
            return `El servidor ajustó los totales (${String(reason.field ?? 'total')}).`;
        case 'payments_mismatch':
            return 'Los pagos no coinciden con el total de la venta.';
        default:
            return typeof reason.type === 'string' ? `Revisión requerida: ${reason.type}.` : 'Revisión requerida.';
    }
}
