import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import TenantLayout from '@/layouts/tenant-layout';
import { paymentMethodLabel } from '@/lib/sales';
import { useTenantFeatures } from '@/lib/tenant-permissions';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, RotateCcw } from 'lucide-react';

interface CreditNoteItemRow {
    id: number;
    product_uuid: string;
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

interface CreditNoteShowProps {
    creditNote: {
        id: number;
        uuid: string;
        folio: string;
        series: string;
        number: number;
        source: string;
        refund_method: string;
        subtotal: string;
        tax_total: string;
        total: string;
        refund_amount: string;
        adjustment_amount: string;
        returned_at: string | null;
        notes: string | null;
        sale: { id: number; folio: string; uuid: string } | null;
        branch: { id: number; name: string } | null;
        warehouse: { id: number; name: string } | null;
        cashier: string | null;
        created_by: string | null;
        items: CreditNoteItemRow[];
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

export default function CreditNoteShow({ creditNote }: CreditNoteShowProps) {
    const { tenant } = usePage<TenantSharedData>().props;
    const { hasFeature } = useTenantFeatures();
    const showLocations = hasFeature('locations');

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Panel',
            href: '/app',
        },
        {
            title: 'Devoluciones',
            href: '/app/credit-notes',
        },
        {
            title: creditNote.folio,
            href: `/app/credit-notes/${creditNote.id}`,
        },
    ];

    const money = new Intl.NumberFormat('es', {
        style: 'currency',
        currency: tenant?.currency ?? 'MXN',
        minimumFractionDigits: 2,
    });

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title={`Nota de crédito ${creditNote.folio}`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-semibold tracking-tight">Nota de crédito {creditNote.folio}</h1>
                            <Badge variant="secondary">
                                <RotateCcw className="mr-1 size-3" />
                                {creditNote.source === 'pos' ? 'POS' : 'Backoffice'}
                            </Badge>
                        </div>
                        <p className="text-muted-foreground text-sm">
                            {formatDateTime(creditNote.returned_at)}
                            {creditNote.sale ? ` · Venta ${creditNote.sale.folio}` : ''}
                            {creditNote.cashier ? ` · Cajero: ${creditNote.cashier}` : ''}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={route('tenant.credit-notes.index')}>
                                <ArrowLeft className="size-4" />
                                Volver a devoluciones
                            </Link>
                        </Button>
                        {creditNote.sale && (
                            <Button asChild>
                                <Link href={route('tenant.sales.show', creditNote.sale.id)}>Ver venta original</Link>
                            </Button>
                        )}
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Total devuelto</CardDescription>
                            <CardTitle className="text-xl font-semibold">{money.format(Number(creditNote.refund_amount))}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">{paymentMethodLabel(creditNote.refund_method)}</CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Venta original</CardDescription>
                            <CardTitle className="text-xl font-semibold">{creditNote.sale?.folio ?? '—'}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">{creditNote.sale?.uuid ?? ''}</CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Cajero / responsable</CardDescription>
                            <CardTitle className="text-lg font-semibold">{creditNote.cashier ?? creditNote.created_by ?? '—'}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">
                            {creditNote.created_by && creditNote.cashier !== creditNote.created_by
                                ? `Registrada por ${creditNote.created_by}`
                                : 'Registro de devolución'}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Reposición de stock</CardDescription>
                            <CardTitle className="text-lg font-semibold">
                                {showLocations ? (creditNote.warehouse?.name ?? '—') : 'Inventario actualizado'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">
                            {showLocations ? (creditNote.branch?.name ?? '—') : `${creditNote.items.length} líneas repuestas al inventario`}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Productos devueltos</CardTitle>
                        <CardDescription>{creditNote.items.length} líneas repuestas al inventario.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[760px] text-sm">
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
                                    {creditNote.items.map((item) => (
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
                                                <span className="text-muted-foreground ml-1 text-xs">{item.tax_included ? 'incl.' : 'adic.'}</span>
                                            </td>
                                            <td className="px-3 py-3 text-right">{money.format(Number(item.line_subtotal))}</td>
                                            <td className="px-3 py-3 text-right font-medium">{money.format(Number(item.line_total))}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="mt-4 ml-auto max-w-xs space-y-2 text-sm">
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Subtotal</span>
                                <span>{money.format(Number(creditNote.subtotal))}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Impuestos</span>
                                <span>{money.format(Number(creditNote.tax_total))}</span>
                            </div>
                            {Number(creditNote.adjustment_amount) !== 0 && (
                                <div className="flex justify-between" data-testid="credit-note-adjustment">
                                    <span className="text-muted-foreground">Ajuste a la cuenta (proporcional)</span>
                                    <span>{money.format(Number(creditNote.adjustment_amount))}</span>
                                </div>
                            )}
                            <div className="flex justify-between border-t pt-2 text-base font-semibold">
                                <span>Total reembolsado</span>
                                <span>{money.format(Number(creditNote.refund_amount))}</span>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {creditNote.notes && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Notas</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-sm whitespace-pre-line">{creditNote.notes}</p>
                        </CardContent>
                    </Card>
                )}
            </div>
        </TenantLayout>
    );
}
