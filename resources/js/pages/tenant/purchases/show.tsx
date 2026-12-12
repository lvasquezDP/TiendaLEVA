import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import TenantLayout from '@/layouts/tenant-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Pencil, XCircle } from 'lucide-react';

interface PurchaseItemRow {
    id: number;
    product_name: string;
    sku: string | null;
    quantity: number;
    unit_cost: string;
    tax_rate: string;
    tax_included: boolean;
    line_subtotal: string;
    line_tax: string;
    line_total: string;
}

interface PurchaseShowProps {
    purchase: {
        id: number;
        status: string;
        status_label: string;
        document_number: string | null;
        purchased_at: string | null;
        received_at: string | null;
        notes: string | null;
        subtotal: string;
        tax_total: string;
        total: string;
        supplier: { id: number; name: string } | null;
        warehouse: { id: number; name: string } | null;
        user: { id: number; name: string } | null;
        items: PurchaseItemRow[];
    };
}

interface TenantSharedData {
    [key: string]: unknown;
    tenant?: {
        currency: string;
    } | null;
}

function formatDate(iso: string | null, withTime = false): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', {
        dateStyle: 'medium',
        ...(withTime ? { timeStyle: 'short' } : {}),
    }).format(new Date(iso.length === 10 ? `${iso}T12:00:00` : iso));
}

function statusVariant(status: string): 'default' | 'secondary' | 'outline' | 'destructive' {
    switch (status) {
        case 'received':
            return 'default';
        case 'draft':
            return 'secondary';
        case 'canceled':
            return 'destructive';
        default:
            return 'outline';
    }
}

export default function PurchaseShow({ purchase }: PurchaseShowProps) {
    const { tenant } = usePage<TenantSharedData>().props;

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Panel',
            href: '/app',
        },
        {
            title: 'Compras',
            href: '/app/purchases',
        },
        {
            title: `Compra #${purchase.id}`,
            href: `/app/purchases/${purchase.id}`,
        },
    ];

    const money = new Intl.NumberFormat('es', {
        style: 'currency',
        currency: tenant?.currency ?? 'USD',
        minimumFractionDigits: 2,
    });

    const receive = () => {
        if (!window.confirm('¿Recibir esta compra? Se sumará el stock al almacén seleccionado.')) {
            return;
        }

        router.post(route('tenant.purchases.receive', purchase.id), {}, { preserveScroll: true });
    };

    const cancel = () => {
        if (!window.confirm('¿Cancelar esta compra? No se modificará el stock.')) {
            return;
        }

        router.post(route('tenant.purchases.cancel', purchase.id), {}, { preserveScroll: true });
    };

    const isDraft = purchase.status === 'draft';

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title={`Compra #${purchase.id}`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-semibold tracking-tight">Compra #{purchase.id}</h1>
                            <Badge variant={statusVariant(purchase.status)}>{purchase.status_label}</Badge>
                        </div>
                        <p className="text-muted-foreground text-sm">
                            {purchase.purchased_at ? formatDate(purchase.purchased_at) : 'Sin fecha'}
                            {purchase.document_number ? ` · ${purchase.document_number}` : ''}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={route('tenant.purchases.index')}>
                                <ArrowLeft className="size-4" />
                                Volver a compras
                            </Link>
                        </Button>
                        {isDraft && (
                            <>
                                <Button asChild variant="outline">
                                    <Link href={route('tenant.purchases.edit', purchase.id)}>
                                        <Pencil className="size-4" />
                                        Editar
                                    </Link>
                                </Button>
                                <Button variant="secondary" onClick={cancel}>
                                    <XCircle className="size-4" />
                                    Cancelar
                                </Button>
                                <Button onClick={receive}>
                                    <CheckCircle2 className="size-4" />
                                    Recibir compra
                                </Button>
                            </>
                        )}
                    </div>
                </div>

                <div className="grid gap-4 lg:grid-cols-[1fr_320px]">
                    <div className="flex flex-col gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle>Productos</CardTitle>
                                <CardDescription>{purchase.items.length} líneas.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[720px] text-sm">
                                        <thead>
                                            <tr className="text-muted-foreground border-b text-left">
                                                <th className="px-3 py-2 font-medium">Producto</th>
                                                <th className="px-3 py-2 text-right font-medium">Cantidad</th>
                                                <th className="px-3 py-2 text-right font-medium">Costo</th>
                                                <th className="px-3 py-2 text-right font-medium">Impuesto</th>
                                                <th className="px-3 py-2 text-right font-medium">Subtotal</th>
                                                <th className="px-3 py-2 text-right font-medium">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {purchase.items.map((item) => (
                                                <tr key={item.id} className="border-b last:border-0">
                                                    <td className="px-3 py-3">
                                                        <p className="font-medium">{item.product_name}</p>
                                                        <p className="text-muted-foreground text-xs">{item.sku ?? '—'}</p>
                                                    </td>
                                                    <td className="px-3 py-3 text-right">
                                                        {item.quantity.toLocaleString('es', { maximumFractionDigits: 3 })}
                                                    </td>
                                                    <td className="px-3 py-3 text-right">{money.format(Number(item.unit_cost))}</td>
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

                        {purchase.notes && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Notas</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <p className="text-sm whitespace-pre-line">{purchase.notes}</p>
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
                                    <span>{money.format(Number(purchase.subtotal))}</span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Impuestos</span>
                                    <span>{money.format(Number(purchase.tax_total))}</span>
                                </div>
                                <div className="flex justify-between border-t pt-2 text-base font-semibold">
                                    <span>Total</span>
                                    <span>{money.format(Number(purchase.total))}</span>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Información</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3 text-sm">
                                <div>
                                    <p className="text-muted-foreground text-xs">Proveedor</p>
                                    <p className="font-medium">{purchase.supplier?.name ?? '—'}</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground text-xs">Almacén de destino</p>
                                    <p className="font-medium">{purchase.warehouse?.name ?? '—'}</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground text-xs">Creada por</p>
                                    <p className="font-medium">{purchase.user?.name ?? '—'}</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground text-xs">Fecha de compra</p>
                                    <p className="font-medium">{formatDate(purchase.purchased_at)}</p>
                                </div>
                                {purchase.received_at && (
                                    <div>
                                        <p className="text-muted-foreground text-xs">Recibida</p>
                                        <p className="font-medium">{formatDate(purchase.received_at, true)}</p>
                                    </div>
                                )}
                                {purchase.document_number && (
                                    <div>
                                        <p className="text-muted-foreground text-xs">Documento</p>
                                        <p className="font-mono text-xs">{purchase.document_number}</p>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </TenantLayout>
    );
}
