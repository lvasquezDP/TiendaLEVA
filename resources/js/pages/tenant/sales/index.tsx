import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { saleStatusVariant, type SaleReviewReason } from '@/lib/sales';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Eye, Search } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface SaleRow {
    id: number;
    folio: string;
    series: string;
    number: number;
    sold_at: string | null;
    status: string;
    status_label: string;
    review_reasons: SaleReviewReason[];
    items_count: number;
    subtotal: string;
    tax_total: string;
    total: string;
    device: string | null;
    branch: string | null;
    warehouse: string | null;
    cashier: string | null;
}

interface DeviceOption {
    id: number;
    name: string;
}

interface SalesIndexProps {
    sales: Paginated<SaleRow>;
    devices: DeviceOption[];
    statuses: Record<string, string>;
    reviewCount: number;
    filters: {
        status: string | null;
        device_id: number | null;
        from: string | null;
        to: string | null;
    };
}

interface TenantSharedData {
    [key: string]: unknown;
    tenant?: {
        currency: string;
    } | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Panel',
        href: '/app',
    },
    {
        title: 'Ventas',
        href: '/app/sales',
    },
];

const selectClassName =
    'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('es', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
}

export default function SalesIndex({ sales, devices, statuses, reviewCount, filters }: SalesIndexProps) {
    const { tenant } = usePage<TenantSharedData>().props;
    const [status, setStatus] = useState(filters.status ?? '');
    const [deviceId, setDeviceId] = useState(filters.device_id ? String(filters.device_id) : '');
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');

    const money = new Intl.NumberFormat('es', {
        style: 'currency',
        currency: tenant?.currency ?? 'MXN',
        minimumFractionDigits: 2,
    });

    const applyFilters: FormEventHandler = (event) => {
        event.preventDefault();

        router.get(
            route('tenant.sales.index'),
            {
                status: status || '',
                device_id: deviceId || '',
                from: from || '',
                to: to || '',
            },
            { preserveState: true, replace: true },
        );
    };

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title="Ventas" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Ventas</h1>
                        <p className="text-muted-foreground text-sm">Tickets sincronizados desde las terminales POS.</p>
                    </div>
                    {reviewCount > 0 && (
                        <Link
                            href={route('tenant.sales.index', { status: 'needs_review' })}
                            className="inline-flex items-center gap-2 rounded-lg border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-sm text-amber-700 dark:text-amber-300"
                        >
                            {reviewCount} {reviewCount === 1 ? 'venta requiere' : 'ventas requieren'} revisión
                        </Link>
                    )}
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Historial de ventas</CardTitle>
                        <CardDescription>{sales.total} ventas registradas.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={applyFilters} className="mb-4 flex flex-wrap items-end gap-3">
                            <div className="grid w-full max-w-xs gap-2">
                                <Label htmlFor="filter_status">Estado</Label>
                                <select
                                    id="filter_status"
                                    value={status}
                                    onChange={(event) => setStatus(event.target.value)}
                                    className={selectClassName}
                                >
                                    <option value="">Todos los estados</option>
                                    {Object.entries(statuses).map(([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="grid w-full max-w-xs gap-2">
                                <Label htmlFor="filter_device">Terminal</Label>
                                <select
                                    id="filter_device"
                                    value={deviceId}
                                    onChange={(event) => setDeviceId(event.target.value)}
                                    className={selectClassName}
                                >
                                    <option value="">Todas las terminales</option>
                                    {devices.map((device) => (
                                        <option key={device.id} value={String(device.id)}>
                                            {device.name}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="grid w-full max-w-xs gap-2">
                                <Label htmlFor="filter_from">Desde</Label>
                                <Input id="filter_from" type="date" value={from} onChange={(event) => setFrom(event.target.value)} />
                            </div>

                            <div className="grid w-full max-w-xs gap-2">
                                <Label htmlFor="filter_to">Hasta</Label>
                                <Input id="filter_to" type="date" value={to} onChange={(event) => setTo(event.target.value)} />
                            </div>

                            <Button type="submit" variant="secondary">
                                <Search className="size-4" />
                                Filtrar
                            </Button>

                            {(filters.status || filters.device_id || filters.from || filters.to) && (
                                <Button asChild variant="ghost">
                                    <Link href={route('tenant.sales.index')}>Limpiar</Link>
                                </Button>
                            )}
                        </form>

                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[960px] text-sm">
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left">
                                        <th className="px-3 py-2 font-medium">Folio</th>
                                        <th className="px-3 py-2 font-medium">Fecha</th>
                                        <th className="px-3 py-2 font-medium">Terminal</th>
                                        <th className="px-3 py-2 font-medium">Sucursal</th>
                                        <th className="px-3 py-2 font-medium">Cajero</th>
                                        <th className="px-3 py-2 text-right font-medium">Artículos</th>
                                        <th className="px-3 py-2 text-right font-medium">Total</th>
                                        <th className="px-3 py-2 font-medium">Estado</th>
                                        <th className="px-3 py-2 text-right font-medium">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {sales.data.map((sale) => (
                                        <tr key={sale.id} className="hover:bg-muted/40 border-b last:border-0">
                                            <td className="px-3 py-3 font-medium">{sale.folio}</td>
                                            <td className="px-3 py-3">{formatDateTime(sale.sold_at)}</td>
                                            <td className="px-3 py-3">{sale.device ?? '—'}</td>
                                            <td className="px-3 py-3">{sale.branch ?? '—'}</td>
                                            <td className="px-3 py-3">{sale.cashier ?? '—'}</td>
                                            <td className="px-3 py-3 text-right">{sale.items_count}</td>
                                            <td className="px-3 py-3 text-right">{money.format(Number(sale.total))}</td>
                                            <td className="px-3 py-3">
                                                <Badge variant={saleStatusVariant(sale.status)}>{sale.status_label}</Badge>
                                            </td>
                                            <td className="px-3 py-3">
                                                <div className="flex justify-end">
                                                    <Button asChild variant="ghost" size="sm">
                                                        <Link href={route('tenant.sales.show', sale.id)}>
                                                            <Eye className="size-4" />
                                                            <span className="sr-only">Ver</span>
                                                        </Link>
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {sales.data.length === 0 && (
                            <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                {filters.status || filters.device_id || filters.from || filters.to
                                    ? 'No hay ventas con esos filtros.'
                                    : 'Todavía no hay ventas sincronizadas.'}
                            </div>
                        )}

                        <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                            <p className="text-muted-foreground text-xs">
                                Página {sales.current_page} de {sales.last_page}
                            </p>
                            <div className="flex gap-2">
                                {sales.prev_page_url ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={sales.prev_page_url}>Anterior</Link>
                                    </Button>
                                ) : (
                                    <Button variant="outline" size="sm" disabled>
                                        Anterior
                                    </Button>
                                )}
                                {sales.next_page_url ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={sales.next_page_url}>Siguiente</Link>
                                    </Button>
                                ) : (
                                    <Button variant="outline" size="sm" disabled>
                                        Siguiente
                                    </Button>
                                )}
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </TenantLayout>
    );
}
