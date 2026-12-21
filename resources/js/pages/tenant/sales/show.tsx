import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import TenantLayout from '@/layouts/tenant-layout';
import { paymentMethodLabel, reviewReasonLabel, saleStatusVariant } from '@/lib/sales';
import { useTenantPermissions } from '@/lib/tenant-permissions';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, CheckCircle2 } from 'lucide-react';

interface SaleItemRow {
    id: number;
    product_name: string;
    sku: string | null;
    quantity: number;
    unit_price: string;
    tax_rate: string;
    tax_included: boolean;
    line_subtotal: string;
    line_tax: string;
    line_total: string;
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
        review_reasons: string[];
        subtotal: string;
        tax_total: string;
        total: string;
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
    };
}

interface TenantSharedData {
    [key: string]: unknown;
    tenant?: {
        currency: string;
    } | null;
}

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
}

export default function SaleShow({ sale }: SaleShowProps) {
    const { tenant } = usePage<TenantSharedData>().props;
    const { can } = useTenantPermissions();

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
                            {sale.review_reasons.map((reason) => (
                                <li key={reason}>{reviewReasonLabel(reason)}</li>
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
                                                <th className="px-3 py-2 text-right font-medium">Precio</th>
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
                                                    <td className="px-3 py-3 text-right">{money.format(Number(item.unit_price))}</td>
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
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Impuestos</span>
                                    <span>{money.format(Number(sale.tax_total))}</span>
                                </div>
                                <div className="flex justify-between border-t pt-2 text-base font-semibold">
                                    <span>Total</span>
                                    <span>{money.format(Number(sale.total))}</span>
                                </div>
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
                                <div>
                                    <p className="text-muted-foreground text-xs">Sucursal</p>
                                    <p className="font-medium">{sale.branch?.name ?? '—'}</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground text-xs">Almacén</p>
                                    <p className="font-medium">{sale.warehouse?.name ?? '—'}</p>
                                </div>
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
