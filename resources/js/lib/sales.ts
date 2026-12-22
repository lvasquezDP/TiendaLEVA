const reviewReasonLabels: Record<string, string> = {
    totals_mismatch: 'Los totales enviados por el cliente no coinciden con el recálculo del servidor.',
    payments_mismatch: 'Los pagos no coinciden con el total de la venta.',
    insufficient_stock: 'Stock insuficiente: la venta dejó inventario negativo.',
};

export type SaleReviewReason =
    | string
    | {
          type?: string;
          field?: string;
          client?: string | number;
          server?: string | number;
          product_uuid?: string;
          product_name?: string;
          requested?: string | number;
          available?: string | number;
          [key: string]: unknown;
      };

export function reviewReasonLabel(reason: SaleReviewReason | null | undefined): string {
    if (typeof reason === 'string') {
        return reviewReasonLabels[reason] ?? reason;
    }

    if (reason !== null && typeof reason === 'object') {
        const type = typeof reason.type === 'string' ? reason.type : '';

        if (type !== '' && reviewReasonLabels[type]) {
            return reviewReasonLabels[type];
        }

        return type !== '' ? type : 'Motivo de revisión desconocido.';
    }

    return 'Motivo de revisión desconocido.';
}

export function reviewReasonKey(reason: SaleReviewReason | null | undefined, index: number): string {
    if (reason !== null && typeof reason === 'object') {
        return `${reason.type ?? 'reason'}-${reason.field ?? reason.product_uuid ?? ''}-${index}`;
    }

    return `${String(reason ?? 'reason')}-${index}`;
}

export function paymentMethodLabel(method: string): string {
    switch (method) {
        case 'cash':
            return 'Efectivo';
        case 'card':
            return 'Tarjeta';
        case 'transfer':
            return 'Transferencia';
        default:
            return method;
    }
}

export function saleStatusVariant(status: string): 'default' | 'secondary' | 'outline' | 'destructive' {
    switch (status) {
        case 'accepted':
            return 'default';
        case 'needs_review':
            return 'destructive';
        default:
            return 'outline';
    }
}

export function cashSessionStatusVariant(status: string): 'default' | 'secondary' | 'outline' | 'destructive' {
    switch (status) {
        case 'open':
            return 'default';
        case 'closed':
            return 'secondary';
        default:
            return 'outline';
    }
}
