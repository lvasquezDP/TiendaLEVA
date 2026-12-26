import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import TenantLayout from '@/layouts/tenant-layout';
import { cashSessionStatusVariant, saleStatusVariant } from '@/lib/sales';
import { useTenantFeatures } from '@/lib/tenant-permissions';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, CheckCircle2 } from 'lucide-react';

interface SessionSaleRow {
    id: number;
    folio: string;
    sold_at: string | null;
    status: string;
    status_label: string;
    items_count: number;
    total: string;
    cash_paid: string;
}

interface SessionMovementRow {
    id: number;
    uuid: string;
    type: string;
    type_label: string;
    amount: string;
    effect_amount: string;
    reason: string;
    cashier: string | null;
    occurred_at: string | null;
    synced_at: string | null;
}

interface CashSessionShowProps {
    session: {
        id: number;
        uuid: string;
        status: string;
        status_label: string;
        opening_amount: string;
        expected_amount: string;
        cash_sales_total: string;
        movements_net: string;
        movements_count: number;
        counted_amount: string | null;
        difference: string | null;
        opened_at: string | null;
        closed_at: string | null;
        notes: string | null;
        device: { id: number; name: string } | null;
        branch: { id: number; name: string } | null;
        warehouse: { id: number; name: string } | null;
        opened_by: string | null;
        closed_by: string | null;
        sales: SessionSaleRow[];
        movements: SessionMovementRow[];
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

export default function CashSessionShow({ session }: CashSessionShowProps) {
    const { tenant } = usePage<TenantSharedData>().props;
    const { hasFeature } = useTenantFeatures();
    const showLocations = hasFeature('locations');

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Panel',
            href: '/app',
        },
        {
            title: 'Cajas',
            href: '/app/cash-sessions',
        },
        {
            title: `Caja #${session.id}`,
            href: `/app/cash-sessions/${session.id}`,
        },
    ];

    const money = new Intl.NumberFormat('es', {
        style: 'currency',
        currency: tenant?.currency ?? 'MXN',
        minimumFractionDigits: 2,
    });

    const difference = session.difference !== null ? Number(session.difference) : null;
    const differenceZero = difference !== null && Math.abs(difference) < 0.005;

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title={`Caja #${session.id}`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <Button asChild variant="ghost" size="sm" className="mb-2 -ml-2">
                        <Link href={route('tenant.cash-sessions.index')}>
                            <ArrowLeft className="size-4" />
                            Cajas
                        </Link>
                    </Button>
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold tracking-tight">Caja #{session.id}</h1>
                        <Badge variant={cashSessionStatusVariant(session.status)}>{session.status_label}</Badge>
                    </div>
                    <p className="text-muted-foreground text-sm">
                        {session.device?.name ?? 'Terminal'}
                        {showLocations && session.branch ? ` · ${session.branch.name}` : ''}
                        {showLocations && session.warehouse ? ` · ${session.warehouse.name}` : ''}
                    </p>
                    <p className="text-muted-foreground text-xs">
                        {session.opened_by ? `Abrió: ${session.opened_by}` : 'Cajero de apertura no registrado'}
                        {session.closed_by ? ` · Cerró: ${session.closed_by}` : ''}
                    </p>
                </div>

                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Apertura</CardDescription>
                            <CardTitle className="text-xl font-semibold">{money.format(Number(session.opening_amount))}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">{formatDateTime(session.opened_at)}</CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Ventas en efectivo</CardDescription>
                            <CardTitle className="text-xl font-semibold">{money.format(Number(session.cash_sales_total))}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">
                            {session.sales.length} {session.sales.length === 1 ? 'venta' : 'ventas'} en la sesión
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Movimientos de efectivo</CardDescription>
                            <CardTitle className="text-xl font-semibold">{money.format(Number(session.movements_net))}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">
                            {session.movements_count} {session.movements_count === 1 ? 'movimiento manual' : 'movimientos manuales'}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Esperado en caja</CardDescription>
                            <CardTitle className="text-xl font-semibold">{money.format(Number(session.expected_amount))}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-xs">Fondo + ventas en efectivo + movimientos</CardContent>
                    </Card>

                    <Card className={!differenceZero && difference !== null ? 'border-amber-500/40' : ''}>
                        <CardHeader className="pb-2">
                            <CardDescription>Contado / diferencia</CardDescription>
                            <CardTitle className="flex items-center gap-2 text-xl font-semibold">
                                {session.counted_amount !== null ? money.format(Number(session.counted_amount)) : '—'}
                                {differenceZero && <CheckCircle2 className="size-4 text-emerald-500" />}
                                {!differenceZero && difference !== null && <AlertTriangle className="size-4 text-amber-500" />}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-xs">
                            {difference !== null ? (
                                <span
                                    className={
                                        differenceZero
                                            ? 'text-emerald-600 dark:text-emerald-400'
                                            : difference > 0
                                              ? 'text-amber-600 dark:text-amber-400'
                                              : 'text-destructive'
                                    }
                                >
                                    Diferencia: {money.format(difference)}
                                </span>
                            ) : (
                                <span className="text-muted-foreground">La caja sigue abierta.</span>
                            )}
                            {session.closed_at && <span className="text-muted-foreground block">Cierre: {formatDateTime(session.closed_at)}</span>}
                        </CardContent>
                    </Card>
                </div>

                {session.notes && (
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-base">Notas de cierre</CardTitle>
                        </CardHeader>
                        <CardContent className="text-sm whitespace-pre-line">{session.notes}</CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>Movimientos manuales de efectivo</CardTitle>
                        <CardDescription>Retiros, depósitos y ajustes registrados desde la terminal durante la sesión.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[780px] text-sm">
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left">
                                        <th className="px-3 py-2 font-medium">Fecha</th>
                                        <th className="px-3 py-2 font-medium">Tipo</th>
                                        <th className="px-3 py-2 font-medium">Motivo</th>
                                        <th className="px-3 py-2 font-medium">Cajero</th>
                                        <th className="px-3 py-2 text-right font-medium">Monto</th>
                                        <th className="px-3 py-2 text-right font-medium">Efecto en caja</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {session.movements.map((movement) => {
                                        const effect = Number(movement.effect_amount);

                                        return (
                                            <tr key={movement.id} className="hover:bg-muted/40 border-b last:border-0">
                                                <td className="px-3 py-3">{formatDateTime(movement.occurred_at)}</td>
                                                <td className="px-3 py-3">
                                                    <Badge variant={movement.type === 'withdrawal' ? 'outline' : 'secondary'}>
                                                        {movement.type_label}
                                                    </Badge>
                                                </td>
                                                <td className="px-3 py-3">{movement.reason}</td>
                                                <td className="px-3 py-3">{movement.cashier ?? '—'}</td>
                                                <td className="px-3 py-3 text-right">{money.format(Number(movement.amount))}</td>
                                                <td
                                                    className={`px-3 py-3 text-right font-medium ${
                                                        effect >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'
                                                    }`}
                                                >
                                                    {effect >= 0 ? '+' : '-'}
                                                    {money.format(Math.abs(effect))}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>

                        {session.movements.length === 0 && (
                            <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                Esta sesión no tiene movimientos manuales de efectivo.
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Ventas de la sesión</CardTitle>
                        <CardDescription>Ventas sincronizadas que quedaron vinculadas a esta caja.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[720px] text-sm">
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left">
                                        <th className="px-3 py-2 font-medium">Folio</th>
                                        <th className="px-3 py-2 font-medium">Fecha</th>
                                        <th className="px-3 py-2 text-right font-medium">Ítems</th>
                                        <th className="px-3 py-2 text-right font-medium">Total</th>
                                        <th className="px-3 py-2 text-right font-medium">Efectivo</th>
                                        <th className="px-3 py-2 font-medium">Estado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {session.sales.map((sale) => (
                                        <tr key={sale.id} className="hover:bg-muted/40 border-b last:border-0">
                                            <td className="px-3 py-3">
                                                <Link
                                                    href={route('tenant.sales.show', sale.id)}
                                                    className="font-medium underline-offset-4 hover:underline"
                                                >
                                                    {sale.folio}
                                                </Link>
                                            </td>
                                            <td className="px-3 py-3">{formatDateTime(sale.sold_at)}</td>
                                            <td className="px-3 py-3 text-right">{sale.items_count}</td>
                                            <td className="px-3 py-3 text-right">{money.format(Number(sale.total))}</td>
                                            <td className="px-3 py-3 text-right">{money.format(Number(sale.cash_paid))}</td>
                                            <td className="px-3 py-3">
                                                <Badge variant={saleStatusVariant(sale.status)}>{sale.status_label}</Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {session.sales.length === 0 && (
                            <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                Esta sesión no tiene ventas registradas.
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </TenantLayout>
    );
}
