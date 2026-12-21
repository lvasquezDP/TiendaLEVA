const reviewReasonLabels: Record<string, string> = {
    totals_mismatch: 'Los totales enviados por el cliente no coinciden con el recálculo del servidor.',
    payments_mismatch: 'Los pagos no coinciden con el total de la venta.',
    insufficient_stock: 'Stock insuficiente: la venta dejó inventario negativo.',
};

export function reviewReasonLabel(reason: string): string {
    return reviewReasonLabels[reason] ?? reason;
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
