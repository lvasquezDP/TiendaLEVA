import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { paymentMethodLabel, reviewReasonKey, reviewReasonLabel, saleStatusVariant, type SaleReviewReason } from '@/lib/sales';
import { useTenantFeatures, useTenantPermissions } from '@/lib/tenant-permissions';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, CheckCircle2, RotateCcw } from 'lucide-react';
import { FormEventHandler, useMemo, useState } from 'react';

interface SaleItemRow {
    id: number;
    product_name: string;
    sku: string | null;
    quantity: number;
    returned_quantity: number;
    returnable_quantity: number;
    unit_price: string;
    discount_type: string | null;
    discount_value: string;
    discount_amount: string;
    discount_reason: string | null;
    tax_rate: string;
    tax_included: boolean;
    line_subtotal: string;
    line_tax: string;
    line_total: string;
}

interface SaleCreditNoteRow {
    id: number;
    folio: string;
    returned_at: string | null;
    refund_method: string;
    refund_amount: string;
    total: string;
    source: string;
    cashier: string | null;
    items_count: number;
}

interface SalePaymentRow {
    id: number;
    method: string;
    amount: string;
    reference: string | null;
}

interface SaleShowProps {
    sale: {
        id: number;
        uuid: string;
        folio: string;
        series: string;
        number: number;
        status: string;
        status_label: string;
        review_reasons: SaleReviewReason[];
        subtotal: string;
        discount_total: string;
        tax_total: string;
        total: string;
        adjustment_amount: string;
        adjustment_reason: string | null;
        tip_amount: string;
        sold_at: string | null;
        synced_at: string | null;
        reviewed_at: string | null;
        notes: string | null;
        device: { id: number; name: string } | null;
        branch: { id: number; name: string } | null;
        warehouse: { id: number; name: string } | null;
        cashier: string | null;
        cashier_uuid: string | null;
        reviewer: { id: number; name: string } | null;
        items: SaleItemRow[];
        payments: SalePaymentRow[];
        credit_notes: SaleCreditNoteRow[];
    };
    canOverrideRefund: boolean;
}

interface TenantSharedData {
    [key: string]: unknown;
    tenant?: {
        currency: string;
    } | null;
    errors?: Record<string, string>;
}

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
}

export default function SaleShow({ sale, canOverrideRefund }: SaleShowProps) {
    const { tenant, errors: pageErrors } = usePage<TenantSharedData>().props;
    const { can } = useTenantPermissions();
    const { hasFeature } = useTenantFeatures();
    const showLocations = hasFeature('locations');
    const canManageReturns = can('returns.manage');
    const returnableItems = useMemo(() => sale.items.filter((item) => item.returnable_quantity > 0), [sale.items]);
    const allowedMethods = useMemo(() => {
        const supported = ['cash', 'card', 'transfer'];

        if (canOverrideRefund) {
            return supported;
        }

        const original = Array.from(new Set(sale.payments.map((payment) => payment.method.toLowerCase())));

        return original.filter((method) => supported.includes(method));
    }, [canOverrideRefund, sale.payments]);
    const [refundMethod, setRefundMethod] = useState(allowedMethods[0] ?? 'cash');
    const [returnNotes, setReturnNotes] = useState('');
    const [quantities, setQuantities] = useState<Record<number, string>>({});
    const [returnError, setReturnError] = useState<string | null>(null);
    const [returnProcessing, setReturnProcessing] = useState(false);

    const submitReturn: FormEventHandler = (event) => {
        event.preventDefault();

        const items = returnableItems
            .map((item) => ({
                sale_item_id: item.id,
                quantity: quantities[item.id] ?? '0',
            }))
            .filter((item) => Number(item.quantity) > 0);

        if (items.length === 0) {
            setReturnError('Indica al menos una cantidad a devolver.');
            return;
        }

        if (allowedMethods.length === 0) {
            setReturnError('No hay un método de reembolso permitido para esta venta.');
            return;
        }

        setReturnError(null);
        setReturnProcessing(true);

        router.post(
            route('tenant.sales.returns.store', sale.id),
            {
                refund_method: refundMethod,
                notes: returnNotes,
                items,
            },
            {
                preserveScroll: true,
                onFinish: () => setReturnProcessing(false),
            },
        );
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Panel',
            href: '/app',
        },
        {
            title: 'Ventas',
            href: '/app/sales',
        },
        {
            title: sale.folio,
            href: `/app/sales/${sale.id}`,
        },
    ];

    const money = new Intl.NumberFormat('es', {
        style: 'currency',
        currency: tenant?.currency ?? 'MXN',
        minimumFractionDigits: 2,
    });

    const isNeedsReview = sale.status === 'needs_review';

    const markReviewed = () => {
        if (!window.confirm('¿Marcar esta venta como revisada? El inventario y los totales no se modifican.')) {
            return;
        }

        router.post(route('tenant.sales.review', sale.id), {}, { preserveScroll: true });
    };

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title={`Venta ${sale.folio}`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-semibold tracking-tight">Venta {sale.folio}</h1>
                            <Badge variant={saleStatusVariant(sale.status)}>{sale.status_label}</Badge>
                        </div>
                        <p className="text-muted-foreground text-sm">
                            {formatDateTime(sale.sold_at)}
                            {sale.device ? ` · ${sale.device.name}` : ''}
                            {sale.cashier ? ` · Cajero: ${sale.cashier}` : ''}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={route('tenant.sales.index')}>
                                <ArrowLeft className="size-4" />
                                Volver a ventas
                            </Link>
                        </Button>
                        {isNeedsReview && can('sales.review') && (
                            <Button onClick={markReviewed}>
                                <CheckCircle2 className="size-4" />
                                Marcar como revisada
                            </Button>
                        )}
                    </div>
                </div>

                {sale.review_reasons.length > 0 && (
                    <div className="rounded-lg border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm text-amber-700 dark:text-amber-300">
                        <p className="mb-1 flex items-center gap-2 font-medium">
                            <AlertTriangle className="size-4" />
                            Esta venta fue marcada para revisión
                        </p>
                        <ul className="list-inside list-disc space-y-1">
                            {sale.review_reasons.map((reason, index) => (
                                <li key={reviewReasonKey(reason, index)}>{reviewReasonLabel(reason)}</li>
                            ))}
                        </ul>
                        {sale.reviewed_at && (
                            <p className="mt-2 text-xs">
                                Revisada el {formatDateTime(sale.reviewed_at)}
                                {sale.reviewer ? ` por ${sale.reviewer.name}` : ''}.
                            </p>
                        )}
                    </div>
                )}

                <div className="grid gap-4 lg:grid-cols-[1fr_320px]">
                    <div className="flex flex-col gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle>Productos</CardTitle>
                                <CardDescription>{sale.items.length} líneas.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[720px] text-sm">
                                        <thead>
                                            <tr className="text-muted-foreground border-b text-left">
                                                <th className="px-3 py-2 font-medium">Producto</th>
                                                <th className="px-3 py-2 text-right font-medium">Cantidad</th>
                                                <th className="px-3 py-2 text-right font-medium">Devuelto</th>
                                                <th className="px-3 py-2 text-right font-medium">Precio</th>
                                                <th className="px-3 py-2 text-right font-medium">Descuento</th>
                                                <th className="px-3 py-2 text-right font-medium">Impuesto</th>
                                                <th className="px-3 py-2 text-right font-medium">Subtotal</th>
                                                <th className="px-3 py-2 text-right font-medium">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {sale.items.map((item) => (
                                                <tr key={item.id} className="border-b last:border-0">
                                                    <td className="px-3 py-3">
                                                        <p className="font-medium">{item.product_name}</p>
                                                        <p className="text-muted-foreground text-xs">{item.sku ?? '—'}</p>
                                                    </td>
                                                    <td className="px-3 py-3 text-right">
                                                        {item.quantity.toLocaleString('es', { maximumFractionDigits: 3 })}
                                                    </td>
                                                    <td className="px-3 py-3 text-right">
                                                        {item.returned_quantity > 0
                                                            ? item.returned_quantity.toLocaleString('es', { maximumFractionDigits: 3 })
                                                            : '—'}
                                                    </td>
                                                    <td className="px-3 py-3 text-right">{money.format(Number(item.unit_price))}</td>
                                                    <td className="px-3 py-3 text-right">
                                                        {Number(item.discount_amount) > 0 ? (
                                                            <div>
                                                                <span>-{money.format(Number(item.discount_amount))}</span>
                                                                {item.discount_reason && (
                                                                    <p className="text-muted-foreground text-xs">{item.discount_reason}</p>
                                                                )}
                                                            </div>
                                                        ) : (
                                                            '—'
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-3 text-right">
                                                        {Number(item.tax_rate)}%
                                                        <span className="text-muted-foreground ml-1 text-xs">
                                                            {item.tax_included ? 'incl.' : 'adic.'}
                                                        </span>
                                                    </td>
                                                    <td className="px-3 py-3 text-right">{money.format(Number(item.line_subtotal))}</td>
                                                    <td className="px-3 py-3 text-right font-medium">{money.format(Number(item.line_total))}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Pagos</CardTitle>
                                <CardDescription>{sale.payments.length} movimientos.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="text-muted-foreground border-b text-left">
                                                <th className="px-3 py-2 font-medium">Método</th>
                                                <th className="px-3 py-2 font-medium">Referencia</th>
                                                <th className="px-3 py-2 text-right font-medium">Monto</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {sale.payments.map((payment) => (
                                                <tr key={payment.id} className="border-b last:border-0">
                                                    <td className="px-3 py-3">{paymentMethodLabel(payment.method)}</td>
                                                    <td className="px-3 py-3 font-mono text-xs">{payment.reference ?? '—'}</td>
                                                    <td className="px-3 py-3 text-right font-medium">{money.format(Number(payment.amount))}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        {sale.notes && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Notas</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <p className="text-sm whitespace-pre-line">{sale.notes}</p>
                                </CardContent>
                            </Card>
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle>Devoluciones y notas de crédito</CardTitle>
                                <CardDescription>
                                    {showLocations
                                        ? 'Devuelve total o parcialmente esta venta. El stock regresa al almacén original mediante un movimiento de devolución y el reembolso queda auditado.'
                                        : 'Devuelve total o parcialmente esta venta. El stock regresa al inventario mediante un movimiento de devolución y el reembolso queda auditado.'}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {sale.credit_notes.length > 0 && (
                                    <div className="space-y-2">
                                        {sale.credit_notes.map((note) => (
                                            <div
                                                key={note.id}
                                                className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3 text-sm"
                                            >
                                                <div className="flex items-center gap-2">
                                                    <RotateCcw className="size-4 text-amber-500" />
                                                    <div>
                                                        <p className="font-medium">{note.folio}</p>
                                                        <p className="text-muted-foreground text-xs">
                                                            {formatDateTime(note.returned_at)} · {paymentMethodLabel(note.refund_method)} ·{' '}
                                                            {note.cashier ?? 'Sin cajero'}
                                                        </p>
                                                    </div>
                                                </div>
                                                <div className="flex items-center gap-2">
                                                    <span className="font-medium">{money.format(Number(note.refund_amount))}</span>
                                                    <Button asChild variant="outline" size="sm">
                                                        <Link href={route('tenant.credit-notes.show', note.id)}>Ver nota</Link>
                                                    </Button>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                )}

                                {canManageReturns && returnableItems.length > 0 ? (
                                    <form onSubmit={submitReturn} className="space-y-4 rounded-lg border p-4">
                                        <div className="space-y-2">
                                            <p className="text-sm font-medium">Cantidades a devolver</p>
                                            {returnableItems.map((item) => (
                                                <div key={item.id} className="flex flex-wrap items-center justify-between gap-2 text-sm">
                                                    <div>
                                                        <p className="font-medium">{item.product_name}</p>
                                                        <p className="text-muted-foreground text-xs">
                                                            Disponible para devolver:{' '}
                                                            {item.returnable_quantity.toLocaleString('es', { maximumFractionDigits: 3 })}
                                                        </p>
                                                    </div>
                                                    <Input
                                                        type="number"
                                                        min="0"
                                                        max={item.returnable_quantity}
                                                        step="0.001"
                                                        value={quantities[item.id] ?? ''}
                                                        onChange={(event) =>
                                                            setQuantities((current) => ({ ...current, [item.id]: event.target.value }))
                                                        }
                                                        placeholder="0"
                                                        className="w-28"
                                                        aria-label={`Cantidad a devolver de ${item.product_name}`}
                                                    />
                                                </div>
                                            ))}
                                            <InputError message={pageErrors?.items} />
                                        </div>

                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div className="grid gap-2">
                                                <Label htmlFor="return_refund_method">Método de reembolso</Label>
                                                <select
                                                    id="return_refund_method"
                                                    value={refundMethod}
                                                    onChange={(event) => setRefundMethod(event.target.value)}
                                                    disabled={allowedMethods.length === 0}
                                                    className="border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                                                >
                                                    {allowedMethods.map((method) => (
                                                        <option key={method} value={method}>
                                                            {paymentMethodLabel(method)}
                                                        </option>
                                                    ))}
                                                </select>
                                                <InputError message={pageErrors?.refund_method} />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="return_notes">Notas (opcional)</Label>
                                                <Input
                                                    id="return_notes"
                                                    value={returnNotes}
                                                    onChange={(event) => setReturnNotes(event.target.value)}
                                                    maxLength={1000}
                                                    placeholder="Motivo de la devolución"
                                                />
                                                <InputError message={pageErrors?.notes} />
                                            </div>
                                        </div>

                                        {(returnError ?? pageErrors?.sale) && (
                                            <p className="text-destructive text-sm">{returnError ?? pageErrors?.sale}</p>
                                        )}

                                        <Button type="submit" disabled={returnProcessing || allowedMethods.length === 0}>
                                            <RotateCcw className="size-4" />
                                            {returnProcessing ? 'Registrando…' : 'Registrar devolución'}
                                        </Button>
                                    </form>
                                ) : canManageReturns ? (
                                    <p className="text-muted-foreground text-sm">
                                        Esta venta ya tiene todas sus unidades devueltas o no tiene artículos devolvibles.
                                    </p>
                                ) : null}
                            </CardContent>
                        </Card>
                    </div>

                    <div className="flex flex-col gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle>Resumen</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2 text-sm">
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Subtotal</span>
                                    <span>{money.format(Number(sale.subtotal))}</span>
                                </div>
                                {Number(sale.discount_total) > 0 && (
                                    <div className="flex justify-between text-amber-600 dark:text-amber-400">
                                        <span>Descuento</span>
                                        <span>-{money.format(Number(sale.discount_total))}</span>
                                    </div>
                                )}
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Impuestos</span>
                                    <span>{money.format(Number(sale.tax_total))}</span>
                                </div>
                                {Number(sale.adjustment_amount) !== 0 && (
                                    <div className="flex justify-between" data-testid="sale-adjustment">
                                        <span className="text-muted-foreground">
                                            Ajuste a la cuenta
                                            {sale.adjustment_reason && <span className="block text-xs">Motivo: {sale.adjustment_reason}</span>}
                                        </span>
                                        <span>{money.format(Number(sale.adjustment_amount))}</span>
                                    </div>
                                )}
                                <div className="flex justify-between border-t pt-2 text-base font-semibold">
                                    <span>Total</span>
                                    <span>{money.format(Number(sale.total))}</span>
                                </div>
                                {Number(sale.tip_amount) > 0 && (
                                    <>
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">Propina</span>
                                            <span>{money.format(Number(sale.tip_amount))}</span>
                                        </div>
                                        <div className="flex justify-between border-t pt-2 text-base font-semibold">
                                            <span>Total cobrado</span>
                                            <span>{money.format(Number(sale.total) + Number(sale.tip_amount))}</span>
                                        </div>
                                    </>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Información</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3 text-sm">
                                <div>
                                    <p className="text-muted-foreground text-xs">Terminal</p>
                                    <p className="font-medium">{sale.device?.name ?? '—'}</p>
                                </div>
                                {showLocations && (
                                    <div>
                                        <p className="text-muted-foreground text-xs">Sucursal</p>
                                        <p className="font-medium">{sale.branch?.name ?? '—'}</p>
                                    </div>
                                )}
                                {showLocations && (
                                    <div>
                                        <p className="text-muted-foreground text-xs">Almacén</p>
                                        <p className="font-medium">{sale.warehouse?.name ?? '—'}</p>
                                    </div>
                                )}
                                <div>
                                    <p className="text-muted-foreground text-xs">Vendida</p>
                                    <p className="font-medium">{formatDateTime(sale.sold_at)}</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground text-xs">Sincronizada</p>
                                    <p className="font-medium">{formatDateTime(sale.synced_at)}</p>
                                </div>
                                {sale.reviewed_at && (
                                    <div>
                                        <p className="text-muted-foreground text-xs">Revisada</p>
                                        <p className="font-medium">
                                            {formatDateTime(sale.reviewed_at)}
                                            {sale.reviewer ? ` · ${sale.reviewer.name}` : ''}
                                        </p>
                                    </div>
                                )}
                                <div>
                                    <p className="text-muted-foreground text-xs">UUID</p>
                                    <p className="font-mono text-xs break-all">{sale.uuid}</p>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </TenantLayout>
    );
}
