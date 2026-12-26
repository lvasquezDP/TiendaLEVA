import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TenantLayout from '@/layouts/tenant-layout';
import { cashSessionStatusVariant } from '@/lib/sales';
import { useTenantFeatures } from '@/lib/tenant-permissions';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Eye, Search } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface CashSessionRow {
    id: number;
    uuid: string;
    status: string;
    status_label: string;
    opening_amount: string;
    expected_amount: string;
    counted_amount: string | null;
    difference: string | null;
    opened_at: string | null;
    closed_at: string | null;
    sales_count: number;
    movements_count: number;
    device: string | null;
    branch: string | null;
    warehouse: string | null;
    opened_by: string | null;
    closed_by: string | null;
}

interface DeviceOption {
    id: number;
    name: string;
}

interface CashSessionsIndexProps {
    sessions: Paginated<CashSessionRow>;
    devices: DeviceOption[];
    statuses: Record<string, string>;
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
        title: 'Cajas',
        href: '/app/cash-sessions',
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

export default function CashSessionsIndex({ sessions, devices, statuses, filters }: CashSessionsIndexProps) {
    const { tenant } = usePage<TenantSharedData>().props;
    const { hasFeature } = useTenantFeatures();
    const showLocations = hasFeature('locations');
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
            route('tenant.cash-sessions.index'),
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
            <Head title="Cajas" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Cajas</h1>
                    <p className="text-muted-foreground text-sm">
                        Sesiones de efectivo abiertas y cerradas desde las terminales POS, con arqueo y diferencias.
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Sesiones de caja</CardTitle>
                        <CardDescription>{sessions.total} sesiones registradas.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={applyFilters} className="mb-4 flex flex-wrap items-end gap-3">
                            <div className="grid w-full max-w-xs gap-2">
                                <Label htmlFor="filter_session_status">Estado</Label>
                                <select
                                    id="filter_session_status"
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
                                <Label htmlFor="filter_session_device">Terminal</Label>
                                <select
                                    id="filter_session_device"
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
                                <Label htmlFor="filter_session_from">Desde</Label>
                                <Input id="filter_session_from" type="date" value={from} onChange={(event) => setFrom(event.target.value)} />
                            </div>

                            <div className="grid w-full max-w-xs gap-2">
                                <Label htmlFor="filter_session_to">Hasta</Label>
                                <Input id="filter_session_to" type="date" value={to} onChange={(event) => setTo(event.target.value)} />
                            </div>

                            <Button type="submit" variant="secondary">
                                <Search className="size-4" />
                                Filtrar
                            </Button>

                            {(filters.status || filters.device_id || filters.from || filters.to) && (
                                <Button asChild variant="ghost">
                                    <Link href={route('tenant.cash-sessions.index')}>Limpiar</Link>
                                </Button>
                            )}
                        </form>

                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[1050px] text-sm">
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left">
                                        <th className="px-3 py-2 font-medium">Sesión</th>
                                        <th className="px-3 py-2 font-medium">{showLocations ? 'Terminal / almacén' : 'Terminal'}</th>
                                        <th className="px-3 py-2 font-medium">Cajero(s)</th>
                                        <th className="px-3 py-2 font-medium">Apertura</th>
                                        <th className="px-3 py-2 font-medium">Cierre</th>
                                        <th className="px-3 py-2 text-right font-medium">Fondo</th>
                                        <th className="px-3 py-2 text-right font-medium">Esperado</th>
                                        <th className="px-3 py-2 text-right font-medium">Contado</th>
                                        <th className="px-3 py-2 text-right font-medium">Diferencia</th>
                                        <th className="px-3 py-2 font-medium">Estado</th>
                                        <th className="px-3 py-2 text-right font-medium">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {sessions.data.map((session) => {
                                        const difference = session.difference !== null ? Number(session.difference) : null;

                                        return (
                                            <tr key={session.id} className="hover:bg-muted/40 border-b last:border-0">
                                                <td className="px-3 py-3">
                                                    <p className="font-medium">Caja #{session.id}</p>
                                                    <p className="text-muted-foreground text-xs">
                                                        {session.sales_count} {session.sales_count === 1 ? 'venta' : 'ventas'}
                                                        {session.movements_count > 0
                                                            ? ` · ${session.movements_count} ${session.movements_count === 1 ? 'movimiento' : 'movimientos'}`
                                                            : ''}
                                                    </p>
                                                </td>
                                                <td className="px-3 py-3">
                                                    <p>{session.device ?? '—'}</p>
                                                    {showLocations && (
                                                        <p className="text-muted-foreground text-xs">
                                                            {[session.branch, session.warehouse].filter(Boolean).join(' · ') || '—'}
                                                        </p>
                                                    )}
                                                </td>
                                                <td className="px-3 py-3">
                                                    {session.opened_by || session.closed_by
                                                        ? [session.opened_by, session.closed_by].filter(Boolean).join(' → ')
                                                        : '—'}
                                                </td>
                                                <td className="px-3 py-3">{formatDateTime(session.opened_at)}</td>
                                                <td className="px-3 py-3">{formatDateTime(session.closed_at)}</td>
                                                <td className="px-3 py-3 text-right">{money.format(Number(session.opening_amount))}</td>
                                                <td className="px-3 py-3 text-right">{money.format(Number(session.expected_amount))}</td>
                                                <td className="px-3 py-3 text-right">
                                                    {session.counted_amount !== null ? money.format(Number(session.counted_amount)) : '—'}
                                                </td>
                                                <td
                                                    className={`px-3 py-3 text-right font-medium ${
                                                        difference === null
                                                            ? ''
                                                            : Math.abs(difference) < 0.005
                                                              ? 'text-emerald-600 dark:text-emerald-400'
                                                              : difference > 0
                                                                ? 'text-amber-600 dark:text-amber-400'
                                                                : 'text-destructive'
                                                    }`}
                                                >
                                                    {difference !== null ? money.format(difference) : '—'}
                                                </td>
                                                <td className="px-3 py-3">
                                                    <Badge variant={cashSessionStatusVariant(session.status)}>{session.status_label}</Badge>
                                                </td>
                                                <td className="px-3 py-3">
                                                    <div className="flex justify-end">
                                                        <Button asChild variant="ghost" size="sm">
                                                            <Link href={route('tenant.cash-sessions.show', session.id)}>
                                                                <Eye className="size-4" />
                                                                <span className="sr-only">Ver caja</span>
                                                            </Link>
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>

                        {sessions.data.length === 0 && (
                            <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                                {filters.status || filters.device_id || filters.from || filters.to
                                    ? 'No hay sesiones de caja con esos filtros.'
                                    : 'Todavía no hay sesiones de caja registradas.'}
                            </div>
                        )}

                        <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                            <p className="text-muted-foreground text-xs">
                                Página {sessions.current_page} de {sessions.last_page}
                            </p>
                            <div className="flex gap-2">
                                {sessions.prev_page_url ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={sessions.prev_page_url}>Anterior</Link>
                                    </Button>
                                ) : (
                                    <Button variant="outline" size="sm" disabled>
                                        Anterior
                                    </Button>
                                )}
                                {sessions.next_page_url ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={sessions.next_page_url}>Siguiente</Link>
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
